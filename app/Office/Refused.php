<?php

namespace App\Office;

use Illuminate\Http\JsonResponse;

/** An action the app does not allow; the message is written for the person at the screen. */
final class Refused extends \RuntimeException
{
    public static function access(string $message = 'You can\'t see this.'): self
    {
        return new self($message, 403);
    }

    public function render(): JsonResponse
    {
        return response()->json(['message' => $this->getMessage()], $this->getCode() ?: 422);
    }

    public function report(): bool
    {
        return true; // expected, not an error for the log
    }
}
