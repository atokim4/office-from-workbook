<?php

namespace App\Import;

/** The file or the action is refused; the message is written for the person at the screen. */
final class RefusedFile extends \RuntimeException
{
    public function render(): \Illuminate\Http\JsonResponse
    {
        return response()->json(['message' => $this->getMessage()], 422);
    }

    public function report(): bool
    {
        return true; // expected, not an error for the log
    }
}
