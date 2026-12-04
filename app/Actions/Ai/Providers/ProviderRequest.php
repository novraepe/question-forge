<?php

namespace App\Actions\Ai\Providers;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;

class ProviderRequest
{
    /** @param array<string, mixed> $body */
    public static function post(PendingRequest $request, string $url, array $body, int $timeout = 35): Response
    {
        return self::send($request, $url, 'POST', ['json' => $body], $timeout);
    }

    /** @param array<string, mixed> $query */
    public static function get(PendingRequest $request, string $url, array $query, int $timeout): Response
    {
        return self::send($request, $url, 'GET', ['query' => $query], $timeout);
    }

    /** @param array<string, mixed> $options */
    private static function send(PendingRequest $request, string $url, string $method, array $options, int $timeout): Response
    {
        if (parse_url($url, PHP_URL_SCHEME) === 'http') {
            $request->withOptions(['proxy' => '']);
        }

        try {
            $response = $request->acceptJson()->withoutRedirecting()->connectTimeout(4)->timeout($timeout)->send($method, $url, $options);
        } catch (ConnectionException) {
            throw new ProviderFailure('connection', 'Koneksi ke provider AI gagal atau melebihi batas waktu.', retryable: true);
        } catch (RequestException $error) {
            $response = $error->response;
        }

        if ($response->successful()) {
            return $response;
        }

        $status = $response->status();

        throw match (true) {
            $status === 429 || $status === 408 || $status >= 500 => new ProviderFailure('unavailable', 'Provider AI sedang sibuk atau tidak tersedia.', retryable: true),
            $status === 401 || $status === 403 => new ProviderFailure('authentication', 'Provider AI menolak autentikasi. Hubungi administrator.'),
            default => new ProviderFailure('request_rejected', 'Provider AI menolak permintaan terstruktur. Periksa kompatibilitas model.'),
        };
    }
}
