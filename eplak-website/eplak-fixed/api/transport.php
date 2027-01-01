<?php
$_SERVER['HTTP_X_REQUESTED_WITH'] = 'XMLHttpRequest';
require_once __DIR__.'/_common.php';
require_once __DIR__.'/../shared/transport.php';
eplakApiHeaders();
if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'GET') eplakJsonError('روش درخواست مجاز نیست.',405);
eplakJson(['success'=>true,'sources'=>eplakTransportSources($pdo)]);
