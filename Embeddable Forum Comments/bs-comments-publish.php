<?php
/** Embeddable Forum Comments: signed requests from your own server. Never call this from a browser. */
$ssi_guest_access = true;
require_once __DIR__ . '/SSI.php';
require_once $sourcedir . '/BoredSkullEmbeddableComments-Publish.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') BSEC_json(array('error' => 'POST required'), 405);
list($status, $response) = BSEC_publish_signed((string) file_get_contents('php://input', false, null, 0, 65537), $_SERVER['HTTP_X_BSEC_TIMESTAMP'] ?? '', $_SERVER['HTTP_X_BSEC_SIGNATURE'] ?? '');
BSEC_json($response, $status);
