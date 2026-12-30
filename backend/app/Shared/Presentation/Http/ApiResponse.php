<?php

declare(strict_types=1);

namespace App\Shared\Presentation\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;

final class ApiResponse
{
    /**
     * @param  array<string, mixed>  $meta
     */
    public static function success(mixed $data, int $status = 200, array $meta = []): JsonResponse
    {
        return response()->json([
            'data' => $data,
            'meta' => array_merge([
                'request_id' => request()->header('X-Request-Id') ?: 'req_'.Str::uuid7()->toString(),
                'timestamp' => now()->toIso8601String(),
            ], $meta),
        ], $status);
    }

    /**
     * RFC 9457 Problem Details error response.
     *
     * @param  array<string, mixed>  $errors
     */
    public static function problem(
        string $title,
        int $status,
        string $code,
        string $detail,
        array $errors = [],
    ): JsonResponse {
        $payload = [
            'type' => 'https://docs.system-management-care.local/errors/'.strtolower(str_replace('_', '-', $code)),
            'title' => $title,
            'status' => $status,
            'code' => $code,
            'detail' => $detail,
            'request_id' => request()->header('X-Request-Id') ?: 'req_'.Str::uuid7()->toString(),
        ];

        if ($errors !== []) {
            $payload['errors'] = $errors;
        }

        return response()->json($payload, $status);
    }
}
