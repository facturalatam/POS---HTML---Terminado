@extends('layouts.app')

@section('titulo', 'Arqueo de caja #'.$caja->id)

@section('contenido')
  <main class="flex-1 overflow-y-auto scroll-thin p-6">
    <div class="mb-4">
      <h1 class="text-2xl font-extrabold">Arqueo de caja #{{ $caja->id }}</h1>
      <p class="text-sm text-gray-500"><a href="{{ route('caja.index') }}" class="hover:text-brand">Caja</a> · Caja #{{ $caja->id }} · Arqueo</p>
    </div>

    @if (session('estado'))
      <div class="mb-4 rounded-lg bg-brand-soft text-brand p-3 text-sm font-semibold">{{ session('estado') }}</div>
    @endif
    @if ($errors->any())
      <div class="mb-4 rounded-lg bg-red-50 text-red-700 p-3 text-sm">
        @foreach ($errors->all() as $error)
          <p>{{ $error }}</p>
        @endforeach
      </div>
    @endif

    <div class="grid lg:grid-cols-3 gap-6">
      <div class="lg:col-span-2 space-y-6">
        @if ($caja->estaAbierta())
          <!-- ---------- Arqueo de caja ---------- -->
          <form method="POST" action="{{ route('caja.arquear', $caja) }}" data-confirmar="¿Guardar el arqueo? Después de guardarlo no se puede cambiar el valor contado." class="bg-white rounded-2xl border border-gray-200 p-6 space-y-3 text-sm">
            @csrf
            <h2 class="text-lg font-bold">Arqueo de caja</h2>

            <div class="text-xs bg-amber-50 text-amber-800 rounded-lg p-3">Cuente el efectivo de la caja y escriba el total. El efectivo esperado se muestra después de guardar.</div>

            <div class="grid grid-cols-2 gap-3">
              <label class="block">Realizado por <input value="{{ auth()->user()->nombre }}" readonly class="mt-1 w-full px-3 py-2 rounded-lg border border-gray-200 bg-gray-50 text-gray-600"></label>
              <label class="block">Efectivo contado <input name="efectivo_contado" type="number" min="0" step="0.01" value="{{ old('efectivo_contado') }}" required autofocus class="mt-1 w-full px-3 py-2 rounded-lg border border-gray-200 focus:outline-none focus:ring-2 focus:ring-brand/30" placeholder="billetes y monedas"></label>
            </div>

            <p class="text-xs text-gray-500">La fecha y hora del arqueo se toman al guardar.</p>

            <div class="flex justify-end gap-2 pt-2">
              <a href="{{ route('caja.index') }}" class="px-4 py-2 rounded-lg border border-gray-200 font-semibold">Cancelar</a>
              <button type="submit" data-enviando="Guardando…" class="px-4 py-2 rounded-lg bg-brand text-white font-semibold hover:bg-brand-dark disabled:opacity-40">Guardar arqueo</button>
            </div>
          </form>
        @endif

        <!-- ---------- Arqueos ---------- -->
        <section class="bg-white rounded-2xl border border-gray-200">
          <div class="p-4 border-b border-gray-100">
            <h2 class="font-bold text-lg">Arqueos</h2>
          </div>
          <div class="overflow-x-auto">
            <table class="w-full text-sm">
              <thead>
                <tr class="text-left text-xs uppercase tracking-wide text-gray-400 border-b border-gray-100">
                  <th class="px-4 py-3 font-semibold">Fecha</th>
                  <th class="px-4 py-3 font-semibold">Realizado por</th>
                  <th class="px-4 py-3 font-semibold text-right whitespace-nowrap">Ventas en efectivo</th>
                  <th class="px-4 py-3 font-semibold text-right whitespace-nowrap">Esperado</th>
                  <th class="px-4 py-3 font-semibold text-right whitespace-nowrap">Contado</th>
                  <th class="px-4 py-3 font-semibold text-right whitespace-nowrap">Diferencia</th>
                  <th class="px-4 py-3 font-semibold">Resultado</th>
                </tr>
              </thead>
              <tbody>
                @forelse ($caja->arqueos as $arqueo)
                  <tr class="border-b border-gray-100 last:border-0 hover:bg-gray-50">
                    <td class="px-4 py-3 whitespace-nowrap">{{ $arqueo->fecha->format('d/m/Y H:i:s') }}</td>
                    <td class="px-4 py-3 text-gray-600">{{ $arqueo->usuario->nombre }}</td>
                    <td class="px-4 py-3 text-right whitespace-nowrap text-gray-600">@pesos($arqueo->ventas_efectivo)</td>
                    <td class="px-4 py-3 text-right whitespace-nowrap">@pesos($arqueo->efectivo_esperado)</td>
                    <td class="px-4 py-3 text-right whitespace-nowrap">@pesos($arqueo->efectivo_contado)</td>
                    @php
                      [$signo, $clases] = match ($arqueo->resultado()) {
                          \App\Models\Arqueo::FALTANTE => ['−', 'bg-red-100 text-red-700'],
                          \App\Models\Arqueo::SOBRANTE => ['+', 'bg-amber-100 text-amber-700'],
                          default => ['', 'bg-green-100 text-green-700'],
                      };
                    @endphp
                    <td class="px-4 py-3 text-right whitespace-nowrap font-semibold">{{ $signo }}@pesos(abs((float) $arqueo->diferencia))</td>
                    <td class="px-4 py-3">
                      <span class="inline-block text-xs font-semibold px-3 py-1 rounded-full whitespace-nowrap {{ $clases }}">{{ $arqueo->textoResultado() }}</span>
                    </td>
                  </tr>
                @empty
                  <tr>
                    <td colspan="7" class="px-4 py-10 text-center text-gray-400">
                      <div class="text-4xl mb-2">🧮</div>
                      Todavía no hay arqueos de esta caja.
                    </td>
                  </tr>
                @endforelse
              </tbody>
            </table>
          </div>
        </section>
      </div>

      <!-- ---------- Datos ---------- -->
      <aside class="bg-white rounded-2xl border border-gray-200 p-4 space-y-3 text-sm self-start">
        <h2 class="font-bold text-lg">Datos de la caja</h2>
        <div><p class="text-xs text-gray-500">Cajero responsable</p><p class="font-semibold">{{ $caja->cajero->nombre }}</p></div>
        <div><p class="text-xs text-gray-500">Apertura</p><p class="font-semibold">{{ $caja->abierta_en->format('d/m/Y H:i:s') }}</p></div>
        <div><p class="text-xs text-gray-500">Base inicial</p><p class="font-semibold">@pesos($caja->base_inicial)</p></div>
        <div><p class="text-xs text-gray-500">Ventas</p><p class="font-semibold">{{ $caja->ventas_count }}</p></div>
        <div>
          <p class="text-xs text-gray-500">Estado</p>
          @if ($caja->estaAbierta())
            <span class="inline-block text-xs font-semibold px-3 py-1 rounded-full whitespace-nowrap bg-green-100 text-green-700">Abierta</span>
          @else
            <span class="inline-block text-xs font-semibold px-3 py-1 rounded-full whitespace-nowrap bg-gray-100 text-gray-600">Cerrada</span>
          @endif
        </div>
        <div><p class="text-xs text-gray-500">Cierre</p><p class="font-semibold">{{ $caja->cerrada_en?->format('d/m/Y H:i:s') ?? '—' }}</p></div>
      </aside>
    </div>
  </main>
@endsection
