<?php

namespace App\Http\Controllers;

use App\Http\Requests\GuardarConfiguracionRequest;
use App\Http\Requests\GuardarEnlaceDianRequest;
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
            'consultasConfiguradas' => $api->consultasConfiguradas(),
        ]);
    }

    public function guardarEnlaceDian(GuardarEnlaceDianRequest $request): RedirectResponse
    {
        $enlace = $request->validated('enlace_dian');
        Configuracion::actual()->update(['enlace_dian' => $enlace]);

        return redirect()
            ->route('configuracion.edit')
            ->with('estado_enlace', $enlace === null ? 'Enlace de la DIAN eliminado.' : 'Enlace de la DIAN guardado.');
    }

    public function update(GuardarConfiguracionRequest $request): RedirectResponse
    {
        Configuracion::actual()->update($request->validated());

        return redirect()
            ->route('configuracion.edit')
            ->with('estado', 'Configuración guardada.');
    }
}
