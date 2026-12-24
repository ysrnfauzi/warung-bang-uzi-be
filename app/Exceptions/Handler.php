<?php

namespace App\Exceptions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;
use Laravel\Lumen\Exceptions\Handler as ExceptionHandler;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;
use Tymon\JWTAuth\Exceptions\JWTException;

/**
 * Semua error dikembalikan sebagai JSON. Pesan ditampilkan langsung ke pengguna,
 * jadi ditulis dalam Bahasa Indonesia.
 */
class Handler extends ExceptionHandler
{
    protected $dontReport = [
        AuthorizationException::class,
        AuthenticationException::class,
        HttpException::class,
        ModelNotFoundException::class,
        ValidationException::class,
        JWTException::class,
    ];

    /** Pesan default per status code bila exception tidak membawa pesan sendiri. */
    public const DEFAULT_MESSAGES = [
        400 => 'Permintaan tidak valid.',
        401 => 'Sesi kamu sudah berakhir. Silakan login lagi.',
        403 => 'Kamu tidak punya akses ke fitur ini.',
        404 => 'Data tidak ditemukan.',
        405 => 'Metode tidak diizinkan.',
        409 => 'Data sudah berubah. Muat ulang halaman.',
        413 => 'Data yang dikirim terlalu besar.',
        422 => 'Data yang dikirim belum benar.',
        429 => 'Terlalu banyak permintaan. Coba lagi sebentar.',
        500 => 'Terjadi kesalahan di server. Coba lagi sebentar.',
        502 => 'Layanan pembayaran sedang bermasalah. Coba lagi sebentar.',
        503 => 'Layanan sedang tidak tersedia. Coba lagi sebentar.',
    ];

    public function report(Throwable $exception)
    {
        parent::report($exception);
    }

    public function render($request, Throwable $e)
    {
        if ($e instanceof ValidationException) {
            $errors = $e->errors();
            $first = collect($errors)->flatten()->first();

            return response()->json([
                'message' => $first ?: self::DEFAULT_MESSAGES[422],
                'errors' => $errors,
            ], 422);
        }

        if ($e instanceof ModelNotFoundException) {
            return $this->json(404);
        }

        if ($e instanceof AuthenticationException || $e instanceof JWTException) {
            return $this->json(401);
        }

        if ($e instanceof AuthorizationException) {
            return $this->json(403, $e->getMessage() !== 'This action is unauthorized.' ? $e->getMessage() : null);
        }

        if ($e instanceof HttpException) {
            $response = $this->json($e->getStatusCode(), $e->getMessage() ?: null);
            foreach ($e->getHeaders() as $name => $value) {
                $response->headers->set($name, $value);
            }

            return $response;
        }

        $body = ['message' => self::DEFAULT_MESSAGES[500]];
        if (config('app.debug')) {
            $body['exception'] = get_class($e);
            $body['error'] = $e->getMessage();
            $body['file'] = $e->getFile().':'.$e->getLine();
        }

        return response()->json($body, 500);
    }

    private function json(int $status, ?string $message = null)
    {
        return response()->json([
            'message' => $message ?: (self::DEFAULT_MESSAGES[$status] ?? self::DEFAULT_MESSAGES[500]),
        ], $status);
    }
}
