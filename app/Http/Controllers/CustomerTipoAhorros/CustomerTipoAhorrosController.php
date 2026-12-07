<?php

namespace App\Http\Controllers\CustomerTipoAhorros;

use App\Http\Controllers\Controller;

class CustomerTipoAhorrosController extends Controller
{
    public function index()
    {
        abort_unless(auth()->user()->admin && auth()->user()->company_id, 403);

        return view('customer-tipo-ahorros.index');
    }
}
