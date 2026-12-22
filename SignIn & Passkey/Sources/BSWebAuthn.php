<?php
/**
 * BoredSkull Sign-in & Passkeys: minimal WebAuthn (passkey) verifier.
 * ISC licence. PHP 7.0+ with the OpenSSL extension.
 *
 * Supports ES256 (-7) and RS256 (-257), which cover virtually all passkey
 * providers. Attestation is not required ("none"): the mod trusts the member's
 * own device, as passkey sites normally do.
 */
if (!defined('SMF')) die('No direct access');

class BSWA_Error extends Exception {}

function BSWA_b64u_encode($bin)
{
	return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
}

function BSWA_b64u_decode($s)
{
	if (!is_string($s))
		throw new BSWA_Error('Invalid base64url data');
	$s = strtr($s, '-_', '+/');
	$pad = strlen($s) % 4;
	if ($pad)
		$s .= str_repeat('=', 4 - $pad);
	$out = base64_decode($s, true);
	if ($out === false)
		throw new BSWA_Error('Invalid base64url data');
	return $out;
}

/* ------------------------------------------------------------------------
 * CBOR (RFC 8949) decoder: just what WebAuthn needs.
 * --------------------------------------------------------------------- */

function BSWA_cbor_decode($data, &$offset = 0, $depth = 0)
{
	static $items = 0;
	if ($depth === 0)
		$items = 0;
	if ($depth > 16 || ++$items > 2000)
		throw new BSWA_Error('CBOR too deep or too long');
	if ($offset >= strlen($data))
		throw new BSWA_Error('CBOR truncated');
	$ib = ord($data[$offset++]);
	$major = $ib >> 5;
	$info = $ib & 0x1f;

	if ($major === 7)
	{
		if ($info === 20)
			return false;
		if ($info === 21)
			return true;
		if ($info === 22 || $info === 23)
			return null;
		$size = array(25 => 2, 26 => 4, 27 => 8);
		if (isset($size[$info]) && $offset + $size[$info] > strlen($data))
			throw new BSWA_Error('CBOR truncated');
		if ($info === 25)
		{
			$offset += 2;
			return 0.0;
		}
		if ($info === 26)
		{
			$v = unpack('G', substr($data, $offset, 4));
			$offset += 4;
			return $v[1];
		}
		if ($info === 27)
		{
			$v = unpack('E', substr($data, $offset, 8));
			$offset += 8;
			return $v[1];
		}
		throw new BSWA_Error('Unsupported CBOR simple value');
	}

	$len = BSWA_cbor_length($data, $offset, $info);
	switch ($major)
	{
		case 0:
			return $len;
		case 1:
			return -1 - $len;
		case 2:
		case 3:
			if ($len > strlen($data) - $offset)
				throw new BSWA_Error('CBOR truncated');
			$v = substr($data, $offset, $len);
			$offset += $len;
			return $major === 2 ? array('__bytes' => $v) : $v;
		case 4:
			if ($len > 1024)
				throw new BSWA_Error('CBOR array too long');
			$out = array();
			for ($i = 0; $i < $len; $i++)
				$out[] = BSWA_cbor_decode($data, $offset, $depth + 1);
			return $out;
		case 5:
			if ($len > 1024)
				throw new BSWA_Error('CBOR map too long');
			$out = array();
			for ($i = 0; $i < $len; $i++)
			{
				$k = BSWA_cbor_decode($data, $offset, $depth + 1);
				if (is_array($k))
					throw new BSWA_Error('Unsupported CBOR map key');
				$out[$k] = BSWA_cbor_decode($data, $offset, $depth + 1);
			}
			return $out;
		case 6:
			return BSWA_cbor_decode($data, $offset, $depth + 1);
	}
	throw new BSWA_Error('Unsupported CBOR type');
}

function BSWA_cbor_length($data, &$offset, $info)
{
	if ($info < 24)
		return $info;
	$sizes = array(24 => 1, 25 => 2, 26 => 4, 27 => 8);
	if (!isset($sizes[$info]))
		throw new BSWA_Error('Indefinite CBOR lengths are not supported');
	$n = $sizes[$info];
	if ($offset + $n > strlen($data))
		throw new BSWA_Error('CBOR truncated');
	$v = 0;
	for ($i = 0; $i < $n; $i++)
		$v = ($v << 8) | ord($data[$offset + $i]);
	$offset += $n;
	// Nothing here is anywhere near this long, and an 8-byte length can come out negative.
	if ($v < 0 && $n === 8)
		throw new BSWA_Error('CBOR length out of range');
	return $v;
}

function BSWA_bytes($v)
{
	if (!is_array($v) || !isset($v['__bytes']))
		throw new BSWA_Error('Expected CBOR bytes');
	return $v['__bytes'];
}

/* ------------------------------------------------------------------------
 * COSE keys to PEM
 * --------------------------------------------------------------------- */

function BSWA_der_len($n)
{
	if ($n < 0x80)
		return chr($n);
	$s = '';
	while ($n > 0)
	{
		$s = chr($n & 0xff) . $s;
		$n >>= 8;
	}
	return chr(0x80 | strlen($s)) . $s;
}

function BSWA_der($tag, $body)
{
	return chr($tag) . BSWA_der_len(strlen($body)) . $body;
}

function BSWA_der_uint($bin)
{
	$bin = ltrim($bin, "\x00");
	if ($bin === '' || (ord($bin[0]) & 0x80))
		$bin = "\x00" . $bin;
	return BSWA_der(0x02, $bin);
}

function BSWA_pem($der)
{
	return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END PUBLIC KEY-----\n";
}

/** Returns array(alg, pem). */
function BSWA_cose_to_pem($cose)
{
	if (!is_array($cose) || !isset($cose[1], $cose[3]))
		throw new BSWA_Error('Invalid credential public key');
	$kty = (int) $cose[1];
	$alg = (int) $cose[3];
	if ($kty === 2 && $alg === -7)
	{
		if ((int) $cose[-1] !== 1)
			throw new BSWA_Error('Only P-256 keys are supported');
		$x = BSWA_bytes($cose[-2]);
		$y = BSWA_bytes($cose[-3]);
		if (strlen($x) !== 32 || strlen($y) !== 32)
			throw new BSWA_Error('Invalid EC key');
		$der = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200') . "\x04" . $x . $y;
		return array(-7, BSWA_pem($der));
	}
	if ($kty === 3 && $alg === -257)
	{
		$n = BSWA_bytes($cose[-1]);
		$e = BSWA_bytes($cose[-2]);
		if (strlen($n) < 256)
			throw new BSWA_Error('RSA key too short');
		$rsa = BSWA_der(0x30, BSWA_der_uint($n) . BSWA_der_uint($e));
		$algid = hex2bin('300d06092a864886f70d0101010500');
		$der = BSWA_der(0x30, $algid . BSWA_der(0x03, "\x00" . $rsa));
		return array(-257, BSWA_pem($der));
	}
	throw new BSWA_Error('Unsupported passkey algorithm');
}

/* ------------------------------------------------------------------------
 * Authenticator data
 * --------------------------------------------------------------------- */

function BSWA_parse_auth_data($ad, $expect_credential)
{
	if (strlen($ad) < 37)
		throw new BSWA_Error('Authenticator data too short');
	$out = array(
		'rp_id_hash' => substr($ad, 0, 32),
		'flags' => ord($ad[32]),
		'sign_count' => unpack('N', substr($ad, 33, 4))[1],
	);
	$out['up'] = (bool) ($out['flags'] & 0x01);
	$out['uv'] = (bool) ($out['flags'] & 0x04);
	$at = (bool) ($out['flags'] & 0x40);
	if ($expect_credential)
	{
		if (!$at || strlen($ad) < 55)
			throw new BSWA_Error('No credential in authenticator data');
		$out['aaguid'] = substr($ad, 37, 16);
		$len = unpack('n', substr($ad, 53, 2))[1];
		if ($len < 16 || $len > 1023 || strlen($ad) < 55 + $len)
			throw new BSWA_Error('Invalid credential ID');
		$out['credential_id'] = substr($ad, 55, $len);
		$off = 55 + $len;
		$out['cose'] = BSWA_cbor_decode($ad, $off);
	}
	return $out;
}

/** The challenge a browser says it is answering, to look up which of ours it was. */
function BSWA_challenge_of($client_data)
{
	$c = is_string($client_data) ? json_decode((string) base64_decode(strtr($client_data, '-_', '+/')), true) : null;
	return is_array($c) && isset($c['challenge']) && is_string($c['challenge']) && preg_match('/^[A-Za-z0-9_-]{20,100}$/', $c['challenge']) ? $c['challenge'] : '';
}

/** $origins: every address this forum answers to. */
function BSWA_check_client_data($json, $type, $challenge, $origins)
{
	$c = json_decode($json, true);
	if (!is_array($c))
		throw new BSWA_Error('Invalid client data');
	if (!isset($c['type']) || $c['type'] !== $type)
		throw new BSWA_Error('Wrong ceremony type');
	if (!isset($c['challenge']) || !hash_equals(BSWA_b64u_encode($challenge), (string) $c['challenge']))
		throw new BSWA_Error('Challenge mismatch');
	if (!isset($c['origin']) || !in_array($c['origin'], (array) $origins, true))
		throw new BSWA_Error('Origin mismatch');
	if (!empty($c['crossOrigin']))
		throw new BSWA_Error('Cross-origin requests are not allowed');
	return $c;
}

/**
 * Verifies navigator.credentials.create() output.
 * $resp: clientDataJSON, attestationObject (base64url). Returns the credential to store.
 */
function BSWA_verify_registration($resp, $challenge, $origins, $rp_id, $require_uv = true)
{
	$client_json = BSWA_b64u_decode(isset($resp['clientDataJSON']) ? $resp['clientDataJSON'] : '');
	BSWA_check_client_data($client_json, 'webauthn.create', $challenge, $origins);
	$off = 0;
	$att = BSWA_cbor_decode(BSWA_b64u_decode(isset($resp['attestationObject']) ? $resp['attestationObject'] : ''), $off);
	if (!is_array($att) || !isset($att['authData']))
		throw new BSWA_Error('Invalid attestation object');
	$ad = BSWA_parse_auth_data(BSWA_bytes($att['authData']), true);
	if (!hash_equals(hash('sha256', $rp_id, true), $ad['rp_id_hash']))
		throw new BSWA_Error('Passkey is for a different site');
	if (!$ad['up'])
		throw new BSWA_Error('User presence not confirmed');
	if ($require_uv && !$ad['uv'])
		throw new BSWA_Error('User verification (PIN, fingerprint or face) is required');
	list($alg, $pem) = BSWA_cose_to_pem($ad['cose']);
	if (!openssl_pkey_get_public($pem))
		throw new BSWA_Error('Public key could not be read');
	$hex = bin2hex($ad['aaguid']);
	return array(
		'credential_id' => BSWA_b64u_encode($ad['credential_id']),
		'public_key' => $pem,
		'alg' => $alg,
		'sign_count' => $ad['sign_count'],
		'aaguid' => substr($hex, 0, 8) . '-' . substr($hex, 8, 4) . '-' . substr($hex, 12, 4) . '-' . substr($hex, 16, 4) . '-' . substr($hex, 20),
	);
}

/**
 * Verifies navigator.credentials.get() output against a stored credential.
 * $resp: clientDataJSON, authenticatorData, signature (base64url). Returns the new sign count.
 */
function BSWA_verify_assertion($resp, $challenge, $origins, $rp_id, $stored, $require_uv = true)
{
	$client_json = BSWA_b64u_decode(isset($resp['clientDataJSON']) ? $resp['clientDataJSON'] : '');
	BSWA_check_client_data($client_json, 'webauthn.get', $challenge, $origins);
	$raw_ad = BSWA_b64u_decode(isset($resp['authenticatorData']) ? $resp['authenticatorData'] : '');
	$ad = BSWA_parse_auth_data($raw_ad, false);
	if (!hash_equals(hash('sha256', $rp_id, true), $ad['rp_id_hash']))
		throw new BSWA_Error('Passkey is for a different site');
	if (!$ad['up'])
		throw new BSWA_Error('User presence not confirmed');
	if ($require_uv && !$ad['uv'])
		throw new BSWA_Error('User verification (PIN, fingerprint or face) is required');
	$sig = BSWA_b64u_decode(isset($resp['signature']) ? $resp['signature'] : '');
	$key = openssl_pkey_get_public($stored['public_key']);
	if (!$key)
		throw new BSWA_Error('Stored key unreadable');
	$ok = openssl_verify($raw_ad . hash('sha256', $client_json, true), $sig, $key, OPENSSL_ALGO_SHA256);
	if ($ok !== 1)
		throw new BSWA_Error('Signature check failed');
	// A counter that goes backwards suggests a cloned authenticator. Many passkeys always report 0.
	$old = (int) $stored['sign_count'];
	if (($old > 0 || $ad['sign_count'] > 0) && $ad['sign_count'] <= $old)
		throw new BSWA_Error('Signature counter did not increase');
	return $ad['sign_count'];
}

/**
 * Friendly name for well-known passkey providers, from the AAGUID the authenticator
 * reports. Only used to suggest a name; unknown or blank AAGUIDs return ''.
 */
function BSWA_authenticator_name($aaguid)
{
	$known = array(
		'ea9b8d66-4d01-1d21-3ce4-b6b48cb575d4' => 'Google Password Manager',
		'adce0002-35bc-c60a-648b-0b25f1f05503' => 'Chrome on Mac',
		'fbfc3007-154e-4ecc-8c0b-6e020557d7bd' => 'iCloud Keychain',
		'dd4ec289-e01d-41c9-bb89-70fa845d4bf2' => 'iCloud Keychain',
		'08987058-cadc-4b81-b6e1-30de50dcbe96' => 'Windows Hello',
		'9ddd1817-af5a-4672-a2b9-3e3dd95000a9' => 'Windows Hello',
		'6028b017-b1d4-4c02-b4b3-afcdafc96bb2' => 'Windows Hello',
		'bada5566-a7aa-401f-bd96-45619a55120d' => '1Password',
		'd548826e-79b4-db40-a3d8-11116f7e8349' => 'Bitwarden',
		'531126d6-e717-415c-9320-3d9aa6981239' => 'Dashlane',
		'0ea242b4-43c4-4a1b-8b17-dd6d0b6baec6' => 'Keeper',
		'b84e4048-15dc-4dd0-8640-f4f60813c8af' => 'NordPass',
		'53414d53-554e-4700-0000-000000000000' => 'Samsung Pass',
	);
	$aaguid = strtolower((string) $aaguid);
	return isset($known[$aaguid]) ? $known[$aaguid] : '';
}
