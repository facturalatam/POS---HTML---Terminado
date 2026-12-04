@php
  $clases = match ($venta->estado) {
    'aceptada' => 'bg-green-100 text-green-700',
    'enviada' => 'bg-amber-100 text-amber-700',
    'rechazada' => 'bg-red-100 text-red-700',
    'error' => 'bg-orange-100 text-orange-700',
    default => 'bg-gray-100 text-gray-600',
  };
@endphp
<span class="inline-block text-xs font-semibold px-3 py-1 rounded-full whitespace-nowrap {{ $clases }}">{{ $venta->textoEstado() }}</span>
