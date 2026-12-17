<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class WithdrawStatusTimeoutController extends Controller
{
    /**
     * M-Pesa timed out answering a status query; the next check retries or flags it to admins.
     */
    public function __invoke(Request $request): JsonResponse
    {
        Log::channel('mpesa')->warning('B2C Status Timeout: ', $request->all());

        return response()->json(['ResultCode' => 0, 'ResultDesc' => 'Accepted']);
    }
}
