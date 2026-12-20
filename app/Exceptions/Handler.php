<?php

namespace App\Exceptions;

use Throwable;
use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;

class Handler extends ExceptionHandler
{
    /**
     * A list of the exception types that are not reported.
     *
     * @var array
     */
    protected $dontReport = [
        //
    ];

    /**
     * A list of the inputs that are never flashed for validation exceptions.
     *
     * @var array
     */
    protected $dontFlash = [
        'actual',
        'password',
        'password_confirmation',
    ];

    /**
     * Report or log an exception.
     *
     * @param  \Exception  $exception
     * @return void
     */
    public function report(Throwable $exception)
    {
        parent::report($exception);
    }

    /**
     * Render an exception into an HTTP response.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Exception  $exception
     * @return \Illuminate\Http\Response
     */
    public function render($request, Throwable $e)
    {
        if ($e instanceof \Illuminate\Database\QueryException && (string) $e->getCode() === '45000'
            && strpos($e->getMessage(), 'Periodo contable cerrado.') !== false) {
            $mensaje = 'Período contable cerrado. Registra el ajuste en un período abierto.';
            return response($mensaje, 409, ['X-Periodo-Cerrado' => '1', 'Content-Type' => 'text/plain; charset=UTF-8']);
        }
        if ($this->isHttpException($e)) {
            $code = $e->getStatusCode();
            if ($code == '404') {
                return response()->view('error/404', [], 404);
            }
        }
        return parent::render($request, $e);
    }
}
