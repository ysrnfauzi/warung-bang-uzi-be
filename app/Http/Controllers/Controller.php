<?php

namespace App\Http\Controllers;

use App\Models\Order;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Laravel\Lumen\Routing\Controller as BaseController;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class Controller extends BaseController
{
    /** Body request saja (JSON atau form), tanpa query string. */
    protected function body(Request $request): array
    {
        if ($request->isJson()) {
            return $request->json()->all();
        }

        return $request->request->all();
    }

    /**
     * Rentang satu hari kalender Asia/Jakarta dalam UTC. $date format Y-m-d, null = hari ini.
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    protected function businessDayRange(?string $date = null): array
    {
        $tz = config('app.business_timezone');

        if ($date !== null && $date !== '') {
            $parsed = preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)
                ? Carbon::createFromFormat('!Y-m-d', $date, $tz)
                : false;
            if (! $parsed || $parsed->format('Y-m-d') !== $date) {
                throw ValidationException::withMessages(['date' => ['Tanggal tidak valid.']]);
            }
            $start = $parsed;
        } else {
            $start = Carbon::now($tz)->startOfDay();
        }

        return [$start->copy()->utc(), $start->copy()->endOfDay()->utc()];
    }

    protected function findOrderOrFail(string $code): Order
    {
        $order = Order::where('order_code', $code)->first();
        if (! $order) {
            throw new NotFoundHttpException('Pesanan tidak ditemukan.');
        }

        return $order;
    }

    protected function userId(Request $request): int
    {
        return (int) $request->user()->id;
    }
}
