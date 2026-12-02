<?php

namespace App\Exceptions;

use Exception;
use Illuminate\Support\Facades\Log;

class LogException extends Exception
{
    public static function makeLog(Exception $e, string $message = '')
    {
        Log::error(
            message: "$message:" . PHP_EOL .
            "Line:" . $e->getLine() . PHP_EOL .
            "Message:" . $e->getMessage() . PHP_EOL .
            "Code:" . $e->getCode() . PHP_EOL .
            "File:" . $e->getFile() . PHP_EOL .
            "Trace:" . $e->getTraceAsString() . PHP_EOL
        );
    }
}
