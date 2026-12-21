<?php
/**
 * AI Assistant - provider drivers
 *
 * @package AIAssistant
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.3.0
 */

if (!defined('SMF'))
	die('No direct access...');

class AIAssistantProvider
{
	/**
	 * Every AI system the mod can talk to. 'type' decides which request format is used.
	 * Models are only defaults - admins can type any model or fetch the live list.
	 */
	public static function definitions()
	{
		return array(
			'openai' => array(
				'label' => 'OpenAI (ChatGPT)',
				'type' => 'openai',
				'base' => 'https://api.openai.com/v1',
				'model' => 'gpt-5-mini',
				'key_required' => true,
				'key_url' => 'https://platform.openai.com/api-keys',
			),
			'anthropic' => array(
				'label' => 'Anthropic (Claude)',
				'type' => 'anthropic',
				'base' => 'https://api.anthropic.com/v1',
				'model' => 'claude-haiku-5-5',
				'key_required' => true,
				'key_url' => 'https://console.anthropic.com/settings/keys',
			),
			'gemini' => array(
				'label' => 'Google Gemini',
				'type' => 'gemini',
				'base' => 'https://generativelanguage.googleapis.com/v1beta',
				'model' => 'gemini-2.5-flash',
				'key_required' => true,
				'key_url' => 'https://aistudio.google.com/apikey',
			),
			'groq' => array(
				'label' => 'GroqCloud (Groq)',
				'type' => 'openai_compat',
				'base' => 'https://api.groq.com/openai/v1',
				'model' => 'llama-3.3-70b-versatile',
				'key_required' => true,
				'key_url' => 'https://console.groq.com/keys',
			),
			'mistral' => array(
				'label' => 'Mistral AI',
				'type' => 'openai_compat',
				'base' => 'https://api.mistral.ai/v1',
				'model' => 'mistral-small-latest',
				'key_required' => true,
				'key_url' => 'https://console.mistral.ai/api-keys',
			),
			'openrouter' => array(
				'label' => 'OpenRouter (many models)',
				'type' => 'openai_compat',
				'base' => 'https://openrouter.ai/api/v1',
				'model' => 'openrouter/auto',
				'key_required' => true,
				'key_url' => 'https://openrouter.ai/keys',
			),
			'custom' => array(
				'label' => 'Custom / self-hosted (OpenAI-compatible)',
				'type' => 'openai_compat',
				'base' => 'http://localhost:11434/v1',
				'model' => 'llama3.2',
				'key_required' => false,
				'custom_base' => true,
				'key_url' => '',
			),
		);
	}

	/**
	 * Send one system + user prompt to a provider.
	 *
	 * @param array $cfg  id, type, base, model, key
	 * @param string $system
	 * @param string $user
	 * @param array $opts max_tokens, temperature, timeout
	 * @return array text, tokens_in, tokens_out, model
	 * @throws Exception
	 */
	public static function complete(array $cfg, $system, $user, array $opts = array())
	{
		$maxTokens = max(64, (int) (isset($opts['max_tokens']) ? $opts['max_tokens'] : 1500));
		$temperature = isset($opts['temperature']) ? (float) $opts['temperature'] : 0.4;
		$timeout = max(5, (int) (isset($opts['timeout']) ? $opts['timeout'] : 45));

		if (empty($cfg['model']))
			throw new Exception('No model configured for ' . $cfg['id']);

		switch ($cfg['type'])
		{
			case 'anthropic':
				return self::anthropic($cfg, $system, $user, $maxTokens, $temperature, $timeout);
			case 'gemini':
				return self::gemini($cfg, $system, $user, $maxTokens, $temperature, $timeout);
			case 'openai':
			case 'openai_compat':
			default:
				return self::openai($cfg, $system, $user, $maxTokens, $temperature, $timeout);
		}
	}

	/**
	 * Return the model ids a provider currently offers.
	 */
	public static function listModels(array $cfg, $timeout = 20)
	{
		$models = array();

		if ($cfg['type'] === 'anthropic')
		{
			$data = self::http('GET', $cfg['base'] . '/models?limit=100', self::anthropicHeaders($cfg), null, $timeout);
			foreach ((isset($data['data']) ? $data['data'] : array()) as $m)
				if (!empty($m['id']))
					$models[] = $m['id'];
		}
		elseif ($cfg['type'] === 'gemini')
		{
			$data = self::http('GET', $cfg['base'] . '/models?pageSize=200', array('x-goog-api-key: ' . $cfg['key']), null, $timeout);
			foreach ((isset($data['models']) ? $data['models'] : array()) as $m)
			{
				if (empty($m['name']))
					continue;
				if (isset($m['supportedGenerationMethods']) && !in_array('generateContent', $m['supportedGenerationMethods']))
					continue;
				$models[] = preg_replace('~^models/~', '', $m['name']);
			}
		}
		else
		{
			$data = self::http('GET', rtrim($cfg['base'], '/') . '/models', self::openaiHeaders($cfg), null, $timeout);
			foreach ((isset($data['data']) ? $data['data'] : array()) as $m)
				if (!empty($m['id']))
					$models[] = $m['id'];
		}

		$models = array_values(array_unique($models));
		sort($models, SORT_NATURAL | SORT_FLAG_CASE);
		return $models;
	}

	/* ---------- OpenAI and OpenAI-compatible (Mistral, OpenRouter, Ollama, LM Studio, DeepSeek, Groq...) ---------- */

	protected static function openai(array $cfg, $system, $user, $maxTokens, $temperature, $timeout)
	{
		$body = array(
			'model' => $cfg['model'],
			'messages' => array(
				array('role' => 'system', 'content' => $system),
				array('role' => 'user', 'content' => $user),
			),
		);

		// OpenAI's current models are reasoning models: they want max_completion_tokens and reject custom temperatures.
		if ($cfg['type'] === 'openai')
		{
			$body['max_completion_tokens'] = $maxTokens;
			if (preg_match('~^gpt-5-mini(?:-|$)~', $cfg['model']))
				$body['reasoning_effort'] = 'low';
		}
		else
		{
			$body['max_tokens'] = $maxTokens;
			$body['temperature'] = $temperature;
		}

		$data = self::http('POST', rtrim($cfg['base'], '/') . '/chat/completions', self::openaiHeaders($cfg), $body, $timeout);

		$text = '';
		if (isset($data['choices'][0]['message']['content']))
		{
			$content = $data['choices'][0]['message']['content'];
			if (is_array($content))
			{
				foreach ($content as $part)
					if (isset($part['text']))
						$text .= $part['text'];
			}
			else
				$text = (string) $content;
		}

		if (trim($text) === '')
		{
			$finish = isset($data['choices'][0]['finish_reason']) ? $data['choices'][0]['finish_reason'] : 'unknown';
			throw new Exception('Empty response from provider (finish reason: ' . $finish . ')');
		}

		return array(
			'text' => self::cleanOutput($text),
			'tokens_in' => isset($data['usage']['prompt_tokens']) ? (int) $data['usage']['prompt_tokens'] : 0,
			'tokens_out' => isset($data['usage']['completion_tokens']) ? (int) $data['usage']['completion_tokens'] : 0,
			'model' => isset($data['model']) ? $data['model'] : $cfg['model'],
		);
	}

	protected static function openaiHeaders(array $cfg)
	{
		global $boardurl, $mbname;

		$headers = array();
		if (!empty($cfg['key']))
			$headers[] = 'Authorization: Bearer ' . $cfg['key'];

		// OpenRouter uses these to attribute traffic; harmless elsewhere so only sent to it.
		if ($cfg['id'] === 'openrouter')
		{
			$headers[] = 'HTTP-Referer: ' . $boardurl;
			$headers[] = 'X-Title: ' . preg_replace('~[\r\n]+~', ' ', un_htmlspecialchars($mbname));
		}

		return $headers;
	}

	/* ---------- Anthropic Claude ---------- */

	protected static function anthropic(array $cfg, $system, $user, $maxTokens, $temperature, $timeout)
	{
		$body = array(
			'model' => $cfg['model'],
			'max_tokens' => $maxTokens,
			'system' => $system,
			'messages' => array(
				array('role' => 'user', 'content' => $user),
			),
			'temperature' => min(1.0, max(0.0, $temperature)),
		);

		$data = self::http('POST', $cfg['base'] . '/messages', self::anthropicHeaders($cfg), $body, $timeout);

		$text = '';
		foreach ((isset($data['content']) ? $data['content'] : array()) as $block)
			if (isset($block['type']) && $block['type'] === 'text')
				$text .= $block['text'];

		if (trim($text) === '')
			throw new Exception('Empty response from provider (stop reason: ' . (isset($data['stop_reason']) ? $data['stop_reason'] : 'unknown') . ')');

		return array(
			'text' => self::cleanOutput($text),
			'tokens_in' => isset($data['usage']['input_tokens']) ? (int) $data['usage']['input_tokens'] : 0,
			'tokens_out' => isset($data['usage']['output_tokens']) ? (int) $data['usage']['output_tokens'] : 0,
			'model' => isset($data['model']) ? $data['model'] : $cfg['model'],
		);
	}

	protected static function anthropicHeaders(array $cfg)
	{
		return array(
			'x-api-key: ' . $cfg['key'],
			'anthropic-version: 2023-06-01',
		);
	}

	/* ---------- Google Gemini ---------- */

	protected static function gemini(array $cfg, $system, $user, $maxTokens, $temperature, $timeout)
	{
		$model = preg_replace('~^models/~', '', $cfg['model']);
		$body = array(
			'systemInstruction' => array('parts' => array(array('text' => $system))),
			'contents' => array(
				array('role' => 'user', 'parts' => array(array('text' => $user))),
			),
			'generationConfig' => array(
				'maxOutputTokens' => $maxTokens,
				'temperature' => $temperature,
			),
		);

		if (preg_match('~^gemini-2\.5-flash(?:-|$)~', $model) && strpos($model, 'lite') === false)
			$body['generationConfig']['thinkingConfig'] = array('thinkingBudget' => 0);

		$data = self::http('POST', $cfg['base'] . '/models/' . rawurlencode($model) . ':generateContent', array('x-goog-api-key: ' . $cfg['key']), $body, $timeout);

		if (empty($data['candidates']))
		{
			$reason = isset($data['promptFeedback']['blockReason']) ? $data['promptFeedback']['blockReason'] : 'no candidates';
			throw new Exception('Gemini returned no answer (' . $reason . ')');
		}

		$text = '';
		foreach ((isset($data['candidates'][0]['content']['parts']) ? $data['candidates'][0]['content']['parts'] : array()) as $part)
			if (isset($part['text']) && empty($part['thought']))
				$text .= $part['text'];

		if (trim($text) === '')
			throw new Exception('Empty response from provider (finish reason: ' . (isset($data['candidates'][0]['finishReason']) ? $data['candidates'][0]['finishReason'] : 'unknown') . ')');

		return array(
			'text' => self::cleanOutput($text),
			'tokens_in' => isset($data['usageMetadata']['promptTokenCount']) ? (int) $data['usageMetadata']['promptTokenCount'] : 0,
			'tokens_out' => isset($data['usageMetadata']['candidatesTokenCount']) ? (int) $data['usageMetadata']['candidatesTokenCount'] : 0,
			'model' => isset($data['modelVersion']) ? $data['modelVersion'] : $model,
		);
	}

	/* ---------- Shared ---------- */

	/**
	 * Strip wrappers models like to add: ```code fences``` around the whole answer and <think> blocks from local reasoning models.
	 */
	protected static function cleanOutput($text)
	{
		$text = preg_replace('~<think\b[^>]*>.*?(?:</think\s*>|$)~is', '', $text);
		if (trim($text) === '')
			throw new Exception('Provider returned no visible answer.');
		$text = trim($text);
		if (preg_match('~^```[a-zA-Z0-9_-]*\R(.*)\R```$~s', $text, $m))
			$text = trim($m[1]);
		return $text;
	}

	/**
	 * Minimal JSON HTTP client on cURL.
	 *
	 * @throws Exception
	 */
	protected static function http($method, $url, array $headers, $body, $timeout)
	{
		if (!function_exists('curl_init'))
			throw new Exception('The PHP cURL extension is required by AI Assistant.');

		if (!preg_match('~^https?://~i', $url))
			throw new Exception('Invalid provider URL.');

		$headers[] = 'Accept: application/json';
		$ch = curl_init($url);
		$options = array(
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_TIMEOUT => $timeout,
			CURLOPT_CONNECTTIMEOUT => min(15, $timeout),
			CURLOPT_FOLLOWLOCATION => false,
			CURLOPT_USERAGENT => 'SMF-AIAssistant/' . (defined('AIASSIST_VERSION') ? AIASSIST_VERSION : '1.0'),
		);

		if (defined('CURLOPT_PROTOCOLS'))
			$options[CURLOPT_PROTOCOLS] = CURLPROTO_HTTP | CURLPROTO_HTTPS;

		if ($method === 'POST')
		{
			$headers[] = 'Content-Type: application/json';
			$options[CURLOPT_POST] = true;
			$options[CURLOPT_POSTFIELDS] = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
		}

		$options[CURLOPT_HTTPHEADER] = $headers;
		curl_setopt_array($ch, $options);

		$response = curl_exec($ch);
		$code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
		$error = curl_error($ch);
		if (PHP_VERSION_ID < 80000)
			curl_close($ch);
		unset($ch);

		if ($response === false)
			throw new Exception('Connection failed: ' . $error);

		$data = json_decode($response, true);

		if ($code >= 400 || !is_array($data))
		{
			$message = 'HTTP ' . $code;
			if (is_array($data))
			{
				if (isset($data['error']['message']))
					$message .= ': ' . $data['error']['message'];
				elseif (isset($data['error']) && is_string($data['error']))
					$message .= ': ' . $data['error'];
				elseif (isset($data['message']) && is_string($data['message']))
					$message .= ': ' . $data['message'];
				elseif (isset($data[0]['error']['message']))
					$message .= ': ' . $data[0]['error']['message'];
			}
			elseif ($code < 400)
				$message = 'Provider did not return JSON';

			throw new Exception(function_exists('mb_substr') ? mb_substr($message, 0, 240, 'UTF-8') : substr($message, 0, 240));
		}

		return $data;
	}
}
