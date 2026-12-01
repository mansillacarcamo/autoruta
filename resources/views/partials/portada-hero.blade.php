@php
    // Banner principal de AutoRuta hecho en HTML (reemplaza la imagen fija banner-portada.jpg).
    // Mantiene la proporción 2087 × 753 y escala con el ancho (unidades cqw), como si fuera una imagen.
    // El collage de la derecha usa las fotos de los últimos autos publicados, así el banner se renueva solo.
    $autosHero = ($ultimos ?? collect())->filter(fn ($v) => $v->fotos->isNotEmpty())->take(3)->values();
    $totalAutos = \App\Models\Vehiculo::activos()->count();
@endphp
<div class="hero">
  <div class="hero-fondo" aria-hidden="true">
    <span class="hero-luz hero-luz-1"></span>
    <span class="hero-luz hero-luz-2"></span>
    <span class="hero-ruta"></span>
  </div>

  <div class="hero-texto">
    <span class="hero-etiqueta"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2a7 7 0 0 0-7 7c0 5.2 7 13 7 13s7-7.8 7-13a7 7 0 0 0-7-7zm0 9.5A2.5 2.5 0 1 1 12 6.5a2.5 2.5 0 0 1 0 5z"/></svg>Región de Los Lagos</span>
    <p class="hero-titulo">Tu próximo auto<br>está en la <span>ruta.</span></p>
    <p class="hero-bajada">Compra y vende autos, camionetas y SUV. Publica <strong>gratis</strong> y habla directo por WhatsApp.</p>

    <form action="{{ route('vehiculos.index') }}" method="get" class="hero-buscador" role="search">
      <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-4-4"/></svg>
      <input type="search" name="q" placeholder="Busca por marca o modelo…" aria-label="Busca por marca o modelo">
      <button type="submit">Buscar</button>
    </form>

    <div class="hero-botones">
      <a href="{{ route('vehiculos.index') }}" class="hero-btn hero-btn-rojo">Ver autos →</a>
      <a href="{{ route('register') }}" class="hero-btn hero-btn-claro">Publicar gratis</a>
    </div>

    <ul class="hero-datos">
      @if ($totalAutos > 0)<li><strong>{{ number_format($totalAutos, 0, ',', '.') }}</strong> autos publicados</li>@endif
      <li><strong>0%</strong> comisión</li>
      <li><strong>WhatsApp</strong> directo</li>
    </ul>
  </div>

  <div class="hero-collage" aria-hidden="true">
    @forelse ($autosHero as $i => $v)
      <div class="hero-auto hero-auto-{{ $i + 1 }}">
        <img src="{{ $v->primeraFotoUrl() }}" alt="" @if ($i === 0) fetchpriority="high" @else loading="lazy" @endif onerror="this.src='{{ asset('img/vehiculo-placeholder.svg') }}'">
        <div class="hero-auto-pie">
          <span>{{ $v->marca }} {{ $v->modelo }} {{ $v->anio }}</span>
          <strong>{{ $v->precioFormateado() }}</strong>
        </div>
      </div>
    @empty
      <div class="hero-auto hero-auto-1 hero-auto-vacio">
        <img src="{{ asset('img/logo-autoruta.png') }}" alt="">
      </div>
    @endforelse
  </div>
</div>
