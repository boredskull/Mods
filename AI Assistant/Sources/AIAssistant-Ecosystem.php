<?php
/**
 * AI Assistant - optional BoredSkull ecosystem API.
 * No hard dependency on other mods; no prompts, post bodies or API keys are shared.
 * Consumers can register SMF integration hooks using add_integration_function.
 *
 * integrate_boredskull_aiassistant_capabilities(&$capabilities):
 *   append array('id' => 'activity_stream', 'label' => 'Activity Stream')
 * integrate_boredskull_aiassistant_event($event, $metadata):
 *   event names: request_completed, topic_summarized, moderation_review, post_held.
 *   Metadata is deliberately limited. Consumers MUST still check permissions,
 *   approval status and board visibility before presenting any item publicly.
 *
 * @package AIAssistant
 * @license ISC
 */
if (!defined('SMF'))
    die('No direct access...');

class AIAssistantEcosystem
{
    public static function capabilities()
    {
        $capabilities = array();
        if (function_exists('call_integration_hook'))
            call_integration_hook('integrate_boredskull_aiassistant_capabilities', array(&$capabilities));
        $safe = array();
        if (is_array($capabilities))
            foreach ($capabilities as $capability)
                if (is_array($capability) && !empty($capability['id']) && !empty($capability['label'])
                    && preg_match('~^[a-z0-9_]{2,40}$~', $capability['id']))
                    $safe[$capability['id']] = array('id' => $capability['id'], 'label' => (string) $capability['label']);
        return array_values($safe);
    }

    public static function emit($event, array $metadata)
    {
        // No public stream of private writing requests: publish only non-sensitive metadata.
        if (!function_exists('call_integration_hook'))
            return;
        $allowed = array('request_completed', 'topic_summarized', 'moderation_review', 'post_held');
        if (!in_array($event, $allowed, true))
            return;
        call_integration_hook('integrate_boredskull_aiassistant_event', array($event, $metadata));
    }
}
