<?php

declare(strict_types=1);

use Thayron\CjDropshipping\Config;

return [

    /*
    | API key from CJdropshipping > Authorization > API.
    */
    'api_key' => env('CJ_API_KEY'),

    'base_uri' => env('CJ_BASE_URI', Config::DEFAULT_BASE_URI),

    /*
    | HTTP timeout in seconds and retry policy for rate limit, server and network errors.
    */
    'timeout' => (float) env('CJ_TIMEOUT', 30),

    'max_retries' => (int) env('CJ_MAX_RETRIES', 2),

    'retry_base_delay_ms' => (int) env('CJ_RETRY_BASE_DELAY_MS', 1000),

    /*
    | Cache store used to keep the access token (null = default store).
    */
    'cache_store' => env('CJ_CACHE_STORE'),

];
