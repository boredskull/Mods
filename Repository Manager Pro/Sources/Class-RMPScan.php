<?php
/**
 * Repository Manager Pro 1.1.1 - reads a package's code and points at the
 * places worth a look before installing.
 *
 * Nothing in the package is run. It knows what harmful code usually needs; it
 * can't tell whether a use of it is harmful.
 *
 * @package RepositoryManagerPro
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 */
if (!defined('SMF'))
	die('No direct access');

class RMP_Scan
{
	const MOST = 200;

	private static $calls = array(
		'eval' => 'run', 'create_function' => 'run', 'shell_exec' => 'run', 'exec' => 'run', 'system' => 'run', 'passthru' => 'run', 'popen' => 'run', 'proc_open' => 'run', 'pcntl_exec' => 'run', 'assert' => 'run',
		'gzinflate' => 'hide', 'gzuncompress' => 'hide', 'gzdecode' => 'hide', 'str_rot13' => 'hide', 'convert_uudecode' => 'hide', 'base64_decode' => 'hide', 'hex2bin' => 'hide',
		'curl_init' => 'net', 'fsockopen' => 'net', 'pfsockopen' => 'net', 'stream_socket_client' => 'net', 'fetch_web_data' => 'net',
	);

	// Words that are also ordinary text. In quotes they only count when the
	// file calls functions by a name that is kept in a variable.
	private static $words = array('eval', 'exec', 'system', 'assert');

	// These open an address as if it were a file.
	private static $openers = array('file_get_contents', 'fopen', 'file', 'readfile', 'copy', 'get_headers', 'simplexml_load_file');

	private static $input = array('$_GET', '$_POST', '$_REQUEST', '$_COOKIE', '$_SERVER', '$_FILES');

	/**
	 * path => contents. Returns a list of array(path, line, kind, what), the
	 * worst kinds first.
	 */
	public static function run(array $contents)
	{
		$found = array();
		foreach ($contents as $path => $data)
		{
			$path = (string) $path;
			$name = strtolower(basename($path));
			$ext = pathinfo($name, PATHINFO_EXTENSION);

			if (in_array($name, array('.htaccess', '.user.ini', 'php.ini'), true))
			{
				if (preg_match('~auto_prepend|auto_append|AddHandler|AddType|SetHandler|ForceType|php_value|ExecCGI~i', $data, $m, PREG_OFFSET_CAPTURE))
					$found[] = array($path, self::line($data, $m[0][1]), 'run', $m[0][0]);
			}
			elseif (preg_match('~^(?:php\d?|phtml|pht|phps|inc)$~D', $ext))
				$found = array_merge($found, self::php($path, $data));
			// SMF runs code from these, or writes it into its own files.
			elseif ($ext === 'xml' || $ext === 'mod')
				$found = array_merge($found, self::xml($path, $data));
			elseif (in_array($ext, array('phar', 'exe', 'so', 'dll', 'sh', 'bat', 'cmd', 'com', 'msi', 'jar', 'zip', 'gz', 'tgz', 'bz2', 'xz', 'tar', 'rar', '7z', 'cgi', 'pl', 'py'), true))
				$found[] = array($path, 0, 'file', '.' . $ext);
			elseif (!in_array($ext, array('txt', 'md', 'html', 'htm'), true) && ($at = stripos($data, '<?php')) !== false)
				$found[] = array($path, self::line($data, $at), 'hide', '<?php');
		}

		$order = array('run' => 0, 'hide' => 1, 'file' => 2, 'net' => 3);
		usort($found, function ($a, $b) use ($order)
		{
			return $order[$a[2]] - $order[$b[2]] ?: (strcmp($a[0], $b[0]) ?: $a[1] - $b[1]);
		});

		return array_slice($found, 0, self::MOST);
	}

	private static function line($data, $at)
	{
		return substr_count(substr($data, 0, $at), "\n") + 1;
	}

	/** Characters that make an editor show code in another order. */
	private static function invisible($path, $data)
	{
		if (preg_match('~\xE2(?:\x80[\xAA-\xAE]|\x81[\xA6-\xA9])~', $data, $m, PREG_OFFSET_CAPTURE))
			return array(array($path, self::line($data, $m[0][1]), 'hide', 'U+202A-2069'));

		return array();
	}

	/**
	 * Package descriptions and modification files. Their code comes in pieces
	 * that don't have to be complete, so this looks for names only.
	 */
	private static function xml($path, $data)
	{
		$out = self::invisible($path, $data);
		$text = html_entity_decode(str_replace(array('<![CDATA[', ']]>'), '', $data), ENT_QUOTES, 'UTF-8');
		// Without comments, but with the same number of lines.
		$plain = preg_replace_callback('~/\*.*?\*/~s', function ($m)
		{
			return str_repeat("\n", substr_count($m[0], "\n"));
		}, $text);
		if ($plain !== null)
			$text = $plain;

		$names = implode('|', array_keys(self::$calls));
		$tests = array(
			array('~(?<![\w$])(?<!->)(?<!::)(?<!function )(' . $names . ')\s*\(~i', null),
			array('~[\'"](' . implode('|', array_diff(array_keys(self::$calls), self::$words)) . ')[\'"]~i', null),
			array('~[=(.]\s*(`)[^`\n]+`~', 'run'),
			array('~(\$_(?:GET|POST|REQUEST|COOKIE))\s*\[[^\]\n]*\]\s*\(~', 'run'),
			array('~\b((?:include|require)(?:_once)?)\b[^;\n]*(?:\$_(?:GET|POST|REQUEST|COOKIE)|[\'"](?:https?|ftp|php|data):)~i', 'run'),
			array('~\b(' . implode('|', self::$openers) . ')\s*\(\s*[\'"](?:https?|ftp)://~i', 'net'),
		);
		foreach ($tests as $test)
		{
			if (!preg_match_all($test[0], $text, $all, PREG_OFFSET_CAPTURE))
				continue;
			foreach (array_slice($all[1], 0, self::MOST) as $m)
			{
				$what = strtolower($m[0]);
				$kind = $test[1] !== null ? $test[1] : self::$calls[$what];
				$out[] = array($path, self::line($text, $m[1]), $kind, $what === '`' ? '`…`' : $m[0] . '()');
			}
		}

		return $out;
	}

	/** The next token that means something, from a place in the list. */
	private static function next(array $tokens, $i)
	{
		$n = count($tokens);
		while (++$i < $n && is_array($tokens[$i]) && in_array($tokens[$i][0], array(T_WHITESPACE, T_COMMENT, T_DOC_COMMENT), true));

		return $i;
	}

	/** Does an address start here? Either a whole string or one with values. */
	private static function address(array $tokens, $i, $kinds = 'https?|ftp|php|data|phar')
	{
		if (isset($tokens[$i]) && $tokens[$i] === '"')
			$i++;

		return isset($tokens[$i]) && is_array($tokens[$i]) && preg_match('~^[\'"]?(?:' . $kinds . '):~i', $tokens[$i][1]);
	}

	private static function php($path, $data)
	{
		$out = self::invisible($path, $data);
		$tokens = token_get_all($data);
		$maybe = array();
		$variable = false;
		$last = null;
		$line = 1;
		$tick = false;
		$members = array(T_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION, T_NEW);
		if (defined('T_NULLSAFE_OBJECT_OPERATOR'))
			$members[] = T_NULLSAFE_OBJECT_OPERATOR;

		foreach ($tokens as $i => $t)
		{
			if (!is_array($t))
			{
				if ($t === '`' && ($tick = !$tick))
					$out[] = array($path, $line, 'run', '`…`');
				$last = $t;
				continue;
			}

			$line = $t[2];
			if (in_array($t[0], array(T_WHITESPACE, T_COMMENT, T_DOC_COMMENT), true))
				continue;

			if ($t[0] === T_EVAL)
				$out[] = array($path, $line, 'run', 'eval()');
			elseif (in_array($t[0], array(T_INCLUDE, T_INCLUDE_ONCE, T_REQUIRE, T_REQUIRE_ONCE), true))
			{
				for ($j = $i + 1; isset($tokens[$j]) && $tokens[$j] !== ';'; $j++)
					if (is_array($tokens[$j]) && (in_array($tokens[$j][1], self::$input, true) || self::address($tokens, $j)))
					{
						$out[] = array($path, $line, 'run', $t[1]);
						break;
					}
			}
			elseif ($t[0] === T_VARIABLE)
			{
				$j = self::next($tokens, $i);
				if (($tokens[$j] ?? '') === '(')
					$variable = true;
				// $_GET['a'](...) calls whatever the visitor asks for.
				elseif (($tokens[$j] ?? '') === '[' && in_array($t[1], self::$input, true))
				{
					for ($deep = 0; isset($tokens[$j]); $j++)
					{
						if ($tokens[$j] === '[')
							$deep++;
						elseif ($tokens[$j] === ']' && !--$deep)
							break;
					}
					if (($tokens[self::next($tokens, $j)] ?? '') === '(')
						$out[] = array($path, $line, 'run', $t[1] . '[…]()');
				}
			}
			elseif ($t[0] === T_CONSTANT_ENCAPSED_STRING)
			{
				$s = substr($t[1], 1, -1);
				// "\x65val" is a way to write a name without it showing.
				$s = strtolower(ltrim($t[1][0] === '"' ? stripcslashes($s) : $s, '\\'));
				$next = $tokens[self::next($tokens, $i)] ?? '';
				// 'role' => 'system' is what every chat service is told.
				$plain = $s === 'system' && ((is_array($last) && $last[0] === T_DOUBLE_ARROW) || (is_array($next) && $next[0] === T_DOUBLE_ARROW));
				if (in_array($s, self::$words, true) && !$plain)
					$maybe[] = array($path, $line, 'run', $s);
				elseif (!$plain && isset(self::$calls[$s]) && self::$calls[$s] !== 'net')
					$out[] = array($path, $line, self::$calls[$s], $s);
				elseif (strlen($s) > 1000 && preg_match('~^[a-z0-9+/=\s]+$~D', $s))
					$out[] = array($path, $line, 'hide', '…');
			}
			else
			{
				$name = strtolower(ltrim($t[1], '\\'));
				$member = is_array($last) && in_array($last[0], $members, true);
				$j = self::next($tokens, $i);
				$call = ($tokens[$j] ?? '') === '(';
				if (isset(self::$calls[$name]))
				{
					// "use function exec as tidy" gives it another name.
					$alias = is_array($last) && $last[0] === T_FUNCTION && is_array($tokens[$j] ?? '') && $tokens[$j][0] === T_AS;
					if ($alias || ($call && !$member))
						$out[] = array($path, $line, self::$calls[$name], $name . '()');
				}
				elseif ($call && !$member)
				{
					if (in_array($name, self::$openers, true) && self::address($tokens, self::next($tokens, $j), 'https?|ftp'))
						$out[] = array($path, $line, 'net', $name . '()');
					elseif (in_array($name, array('call_user_func', 'call_user_func_array', 'array_map'), true))
						$variable = true;
				}
			}

			$last = $t;
			$line += substr_count($t[1], "\n");
		}

		return $variable ? array_merge($out, $maybe) : $out;
	}
}
