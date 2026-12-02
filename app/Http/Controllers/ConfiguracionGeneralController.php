<?php

namespace App\Http\Controllers;

use Illuminate\View\View;

class ConfiguracionGeneralController extends Controller
{
    public function edit(): View
    {
        return view('admin.configuracion-general.edit');
    }
}
