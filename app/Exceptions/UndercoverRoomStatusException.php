<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

class UndercoverRoomStatusException extends HttpException
{
    public function __construct(
        int $statusCode,
        public readonly string $errorCode,
        string $message
    ) {
        parent::__construct($statusCode, $message);
    }

    public function render(Request $request): JsonResponse
    {
        return response()->json([
            'success' => false,
            'code' => $this->errorCode,
            'message' => $this->getMessage(),
        ], $this->getStatusCode());
    }
}
