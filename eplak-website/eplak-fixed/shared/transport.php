<?php
declare(strict_types=1);

/** External information sources only: never fetch administrator URLs server-side. */
function eplakTransportUrl($value): string {
    if (!is_string($value)) return '';
    $url = trim($value);
    if ($url === '' || strlen($url) > 1800 || preg_match('/[\x00-\x20\x7f]/', $url) || !filter_var($url, FILTER_VALIDATE_URL)) return '';
    $parts = parse_url($url);
    if (!is_array($parts) || strtolower($parts['scheme'] ?? '') !== 'https' || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])) return '';
    return $url;
}
function eplakTransportSources(PDO $pdo): array {
    // A third-party rail publication, not an official live feed.
    $default = 'https://rah-ahan.ir/%D8%A8%D8%B1%D9%86%D8%A7%D9%85%D9%87-%D8%AD%D8%B1%DA%A9%D8%AA-%D9%82%D8%B7%D8%A7%D8%B1%D9%87%D8%A7%DB%8C-%D8%AD%D9%88%D9%85%D9%87-%D8%A7%DB%8C-%D8%B1%D8%A7%D9%87-%D8%A2%D9%87%D9%86-%D8%AA%D9%87%D8%B1/';
    return [
        'fleet' => eplakTransportUrl(eplakAppSetting($pdo,'transport_fleet_url','')),
        'train' => eplakTransportUrl(eplakAppSetting($pdo,'transport_train_url',$default)),
    ];
}
