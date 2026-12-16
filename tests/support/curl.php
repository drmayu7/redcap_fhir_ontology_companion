<?php

declare(strict_types=1);

/**
 * PHP looks for an unqualified function in the current namespace first, so these replace curl for the
 * module's code. The module must therefore call curl functions without a leading backslash.
 */

namespace DrMayu7\FhirOntologyCompanion;

use DrMayu7\FhirOntologyCompanion\Tests\support\FakeTerminologyServer;
use LogicException;

final class FakeCurlHandle
{
    /** @var array<int, mixed> */
    public array $options = [];

    public int $errno = CURLE_OK;
    public int $status = 0;
}

function curl_init(?string $url = null): FakeCurlHandle
{
    $handle = new FakeCurlHandle();
    if ($url !== null) {
        $handle->options[CURLOPT_URL] = $url;
    }
    return $handle;
}

/** @param mixed $value */
function curl_setopt(FakeCurlHandle $handle, int $option, $value): bool
{
    $handle->options[$option] = $value;
    return true;
}

/** @param array<int, mixed> $options */
function curl_setopt_array(FakeCurlHandle $handle, array $options): bool
{
    $handle->options = $options + $handle->options;
    return true;
}

/** @return string|false */
function curl_exec(FakeCurlHandle $handle)
{
    if (empty($handle->options[CURLOPT_RETURNTRANSFER])) {
        throw new LogicException('Without CURLOPT_RETURNTRANSFER, curl would print the reply into the page.');
    }
    $outcome = FakeTerminologyServer::current()->receive($handle->options);
    $handle->errno = $outcome['errno'];
    $handle->status = $outcome['status'];
    return $outcome['errno'] === CURLE_OK ? $outcome['body'] : false;
}

function curl_errno(FakeCurlHandle $handle): int
{
    return $handle->errno;
}

/** Real curl's text can name the host or proxy, so the fake adds the address that it was given. */
function curl_error(FakeCurlHandle $handle): string
{
    return $handle->errno === CURLE_OK
        ? ''
        : \curl_strerror($handle->errno) . ': ' . ($handle->options[CURLOPT_URL] ?? '');
}

/** @return mixed */
function curl_getinfo(FakeCurlHandle $handle, ?int $option = null)
{
    if ($option === null) {
        return ['http_code' => $handle->status];
    }
    if ($option === CURLINFO_RESPONSE_CODE) {
        return $handle->status;
    }
    throw new LogicException("The fake terminology server doesn't know curl_getinfo() option $option.");
}

function curl_close(FakeCurlHandle $handle): void
{
}
