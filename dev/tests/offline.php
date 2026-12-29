<?php
declare(strict_types=1);

namespace PrestaShopCloudPrint;

// Controller and hook tests use the module's default client. Simulate a failed cURL
// transfer before DNS resolution, even if the test host has a proxy configured.
function curl_exec(\CurlHandle $request): bool
{
    $url = curl_getinfo($request, CURLINFO_EFFECTIVE_URL);
    \check(str_starts_with($url, \Api::INTERNAL_URL . '/flows'), 'Unexpected outbound request');
    \Api::$offlineRequests[] = $url;

    return false;
}
