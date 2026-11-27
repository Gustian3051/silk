<?php

namespace App\Exceptions;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

class Handler extends ExceptionHandler
{
    /**
     * A list of exception types with their corresponding custom log levels.
     *
     * @var array<class-string<\Throwable>, \Psr\Log\LogLevel::*>
     */
    protected $levels = [
        //
    ];

    /**
     * A list of the exception types that are not reported.
     *
     * @var array<int, class-string<\Throwable>>
     */
    protected $dontReport = [
        //
    ];

    /**
     * A list of the inputs that are never flashed to the session on validation exceptions.
     *
     * @var array<int, string>
     */
    protected $dontFlash = [
        'current_password',
        'password',
        'password_confirmation',
        'password_lama',
        'konfirmasi_password',
    ];

    /**
     * Register the exception handling callbacks for the application.
     */
    public function register(): void
    {
        $this->reportable(function (Throwable $e) {
            //
        });
    }

    public function render($request, Throwable $exception)
    {
        // 1451: baris masih dirujuk data lain (foreign key restrict)
        if ($exception instanceof QueryException && ($exception->errorInfo[1] ?? null) === 1451 && !$request->expectsJson()) {
            return back()->with('error', 'Data tidak dapat dihapus karena masih digunakan oleh data lain.');
        }

        if ($exception instanceof HttpException) {
            if ($exception->getStatusCode() == 403) {
                return response()->view('pages.errors.403', [], 403);
            } elseif ($exception->getStatusCode() == 404) {
                return response()->view('pages.errors.404', [], 404);
            } elseif ($exception->getStatusCode() == 419) {
                return response()->view('pages.errors.419', [], 419);
            } elseif ($exception->getStatusCode() == 429) {
                return response()->view('pages.errors.429', [], 429);
            } elseif ($exception->getStatusCode() == 500) {
                return response()->view('pages.errors.500', [], 500);
            }
        }

        // elseif ($exception instanceof \Illuminate\Database\QueryException) {
        //     return response()->view('pages.errors.database', [], 500);
        // }

        return parent::render($request, $exception);
    }
}
