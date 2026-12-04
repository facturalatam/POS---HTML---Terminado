<?php

namespace App\Http\Controllers;

use App\Http\Requests\GuardarConfiguracionRequest;
use App\Models\Configuracion;
use App\Services\ApiDianService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class ConfiguracionController extends Controller
{
    public function edit(ApiDianService $api): View
    {
        return view('configuracion.edit', [
            'configuracion' => Configuracion::actual(),
            'apiConfigurado' => $api->configurado(),
            'apiUrl' => config('services.apidian.url'),
        ]);
    }

    public function update(GuardarConfiguracionRequest $request): RedirectResponse
    {
        Configuracion::actual()->update($request->validated());

        return redirect()
            ->route('configuracion.edit')
            ->with('estado', 'Configuración guardada.');
    }
}
