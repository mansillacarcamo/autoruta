@php
    // Slider publicitario del inicio: hasta 4 avisos (posiciones slider_1 … slider_4, 1200 × 330 px).
    // Sin avisos contratados se muestra la invitación a publicar un vehículo.
    $posicionesSlider = ['slider_1', 'slider_2', 'slider_3', 'slider_4'];
    $bannersSlider = \App\Models\AnuncianteBanner::whereIn('posicion', $posicionesSlider)
        ->whereHas('anunciante', fn ($q) => $q->activos())
        ->orderBy('orden')
        ->get();
    $slides = collect($posicionesSlider)->map(fn ($p) => $bannersSlider->firstWhere('posicion', $p))->filter()->values();
@endphp
<section class="seccion contenedor">
  @if ($slides->isEmpty())
    <div class="promo-doble">
      <div class="promo">
        <span class="promo-badge">100% GRATIS</span>
        <h2>¿Tienes un vehículo para vender?</h2>
        <p>Publica gratis en minutos, sin comisión por venta.</p>
        <ul class="promo-beneficios">
          <li>Sin comisión</li>
          <li>Hasta {{ config('autoruta.max_fotos_vehiculo') }} fotos</li>
          <li>Contacto directo por WhatsApp</li>
        </ul>
        <a href="{{ route('register') }}" class="btn btn-acento promo-boton">Publicar mi vehículo →</a>
      </div>

      @php
          $waSistema = 'https://wa.me/' . preg_replace('/\D/', '', config('autoruta.contacto_whatsapp'))
              . '?text=' . rawurlencode('Hola, quiero información del sistema Gestión Automotriz para mi automotora.');
      @endphp
      <div class="promo promo-sistema">
        <img src="{{ asset('img/logo-gestion-automotriz.png') }}" alt="Gestión Automotriz" class="promo-sistema-logo" width="440" height="130" loading="lazy">
        <h2>¿Buscas un sistema para tu automotora? ¡Lo tenemos!</h2>
        <p>Control total de tu automotora, en un solo lugar.</p>
        <ul class="promo-sistema-lista">
          <li>
            <span class="promo-sistema-icono" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M5 17h14v-5l-2-5H7l-2 5v5z"/><path d="M5 12h14"/><circle cx="8" cy="15" r="1"/><circle cx="16" cy="15" r="1"/><path d="M6 17v2M18 17v2"/></svg></span>
            <div><strong>Stock y fichas</strong><span>Registro completo de cada vehículo, con fotos y ficha en PDF.</span></div>
          </li>
          <li>
            <span class="promo-sistema-icono" aria-hidden="true"><svg viewBox="0 0 24 24"><rect x="5" y="4" width="14" height="17" rx="2"/><path d="M9 4h6v3H9z"/><path d="M9 13l2 2 4-4"/></svg></span>
            <div><strong>Revisión de negocio</strong><span>Toma, gastos, pagos y contribución de cada venta.</span></div>
          </li>
          <li>
            <span class="promo-sistema-icono" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M4 4v16h16"/><path d="M7 15l4-4 3 3 5-6"/><path d="M15 8h4v4"/></svg></span>
            <div><strong>Ventas y estadísticas</strong><span>Días en stock, vendidos del mes y créditos al día.</span></div>
          </li>
        </ul>
        <a href="{{ $waSistema }}" target="_blank" rel="noopener" class="btn btn-acento promo-boton">Quiero el sistema →</a>
      </div>
    </div>
  @else
    <div class="slider-pub" data-slider-pub aria-roledescription="carrusel" aria-label="Publicidad">
      <div class="slider-pub-pista">
        @foreach ($slides as $i => $slide)
          <{{ $slide->etiqueta() }} {!! $slide->atributosClic() !!} class="slider-pub-slide"
             @if ($i > 0) inert @endif aria-label="Publicidad {{ $i + 1 }} de {{ $slides->count() }}">
            @include('partials.banner-medio', ['banner' => $slide, 'alt' => $slide->anunciante?->nombre_negocio ?? 'Publicidad'])
          </{{ $slide->etiqueta() }}>
        @endforeach
      </div>
      @if ($slides->count() > 1)
        <button type="button" class="slider-pub-flecha anterior" aria-label="Anterior">&#8249;</button>
        <button type="button" class="slider-pub-flecha siguiente" aria-label="Siguiente">&#8250;</button>
        <div class="slider-pub-puntos">
          @foreach ($slides as $i => $slide)
            <button type="button" class="{{ $i === 0 ? 'activo' : '' }}" aria-label="Ir a la publicidad {{ $i + 1 }}"></button>
          @endforeach
        </div>
      @endif
      <span class="slider-pub-etiqueta">Publicidad</span>
    </div>
    @include('partials.slider-pub-script')
  @endif
</section>
