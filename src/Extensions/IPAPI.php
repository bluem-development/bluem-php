<?php

/**
 * © 2026 - Bluem Payment & Identity: https://bluem.nl
 *
 * This source file is subject to the license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Bluem\BluemPHP\Extensions;

use JsonException;

if (! defined("BLUEM_STATIC_IPAPI_KEY")) {
    define("BLUEM_STATIC_IPAPI_KEY", "ec7b6c41a0f51d87cfc8c53fcf64fe83");
}

/**
 * IPAPI Integration class:
 * goal of this integration is to allow IP Geolocation determination to filter request IPs
 * check https://ipstack.com for more information on the integration
 */
class IPAPI
{
    private const string COUNTRY_CODE_NETHERLANDS = "NL";

    private string $baseURL = "https://api.ipstack.com/";

    private string $accessKey = BLUEM_STATIC_IPAPI_KEY;

    /**
     * Verify if a given or server IP is country coded NL (and default to true in case of error)
     * reference: https://www.javatpoint.com/how-to-get-the-ip-address-in-php
     */
    public function CheckIsNetherlands(string $ip = ""): bool
    {
        $result = $this->QueryIP($ip);

        // Only a valid foreign result can exempt a customer from verification.
        $country = $result['country_code'] ?? null;
        return !is_array($result)
            || (isset($result['success']) && $result['success'] !== true)
            || !is_string($country)
            || !preg_match('/^[A-Z]{2}$/D', $country)
            || $country === self::COUNTRY_CODE_NETHERLANDS;
    }

    /**
     * Retrieve geolocation information of the given IP or if not given tries to infer the current IP.
     */
    public function QueryIP(string $ip = ""): mixed
    {
        if ($ip === '') {
            $ip = $this->GetCurrentIP();
        }
        if ($ip === '') {
            return null;
        }
        if (!filter_var($ip, FILTER_VALIDATE_IP)) {
            return false;
        }

        $ch = curl_init($this->baseURL . $ip . '?access_key=' . rawurlencode($this->accessKey));
        if (
            !$ch || !curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT_MS => 500,
            CURLOPT_TIMEOUT_MS => 1500,
            CURLOPT_FAILONERROR => true,
            ])
        ) {
            return false;
        }

        $json = curl_exec($ch);
        if (!is_string($json)) {
            return false;
        }

        try {
            return json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return false;
        }
    }

    /**
     * Retrieve the current IP from the server, if possible
     */
    public function GetCurrentIP(): string
    {
        $ip = "";

        //whether ip is from the remote address
        if (!empty($_SERVER['REMOTE_ADDR'])) {
            $ip = $_SERVER['REMOTE_ADDR'];
        } elseif (!empty($_SERVER['HTTP_CLIENT_IP'])) {
            //whether ip is from the share internet
            $ip = $_SERVER['HTTP_CLIENT_IP'];
        } elseif (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            //whether ip is from the proxy
            $ip = $_SERVER['HTTP_X_FORWARDED_FOR'];
        }

        return $ip;
    }
}
