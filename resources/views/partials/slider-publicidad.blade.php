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
      @php
          $waSistema = 'https://wa.me/' . preg_replace('/\D/', '', config('autoruta.contacto_whatsapp'))
              . '?text=' . rawurlencode('Hola, quiero información del sistema Gestión Automotriz para mi automotora.');
      @endphp
      {{-- Estilos aquí mismo (no en style.css) para que la tarjeta se vea bien aunque el navegador tenga el CSS viejo en caché. --}}
      <style>
        .promo.gsa { display: grid; gap: 18px 32px; align-items: center; max-width: 980px; margin: 0 auto; padding: 24px 22px; text-align: center; }
        .gsa-intro { display: flex; flex-direction: column; align-items: center; }
        .gsa-nuevo { display: inline-flex; align-items: center; gap: 6px; padding: 5px 12px; border-radius: 999px; background: var(--acento); color: #fff;
          font-size: 11px; font-weight: 800; letter-spacing: 1.2px; text-transform: uppercase; animation: promo-pulso 1.8s ease-in-out infinite; }
        .gsa-logo { display: block; width: 100%; max-width: 190px; height: auto; margin-top: 12px; border-radius: 6px; }
        .promo.gsa h2 { margin: 10px 0 4px; font-size: 19px; line-height: 1.25; }
        .promo.gsa p { font-size: 14px; }
        .gsa-boton { margin-top: 14px; padding: 10px 22px; font-size: 15px; }
        .gsa-lista { list-style: none; margin: 0; padding: 0; display: grid; gap: 10px; text-align: left; }
        .gsa-lista li { display: flex; gap: 10px; align-items: center; padding: 10px 12px; border-radius: 10px; background: rgba(255,255,255,.04); border: 1px solid rgba(255,255,255,.08); }
        .gsa-lista strong { display: block; color: #fff; font-size: 14px; }
        .gsa-lista span { display: block; color: #cfcfcf; font-size: 13px; line-height: 1.35; }
        .gsa-icono { flex-shrink: 0; width: 34px; height: 34px; border-radius: 9px; display: inline-flex; align-items: center; justify-content: center;
          background: rgba(217,7,24,.15); border: 1px solid rgba(217,7,24,.45); }
        .gsa-icono svg { width: 18px; height: 18px; fill: none; stroke: #ff4d55; stroke-width: 1.8; stroke-linecap: round; stroke-linejoin: round; }
        @media (min-width: 900px) { .promo.gsa { grid-template-columns: 1fr 1.1fr; padding: 26px 32px; } }
      </style>
      <div class="promo gsa">
        <div class="gsa-intro">
          <span class="gsa-nuevo">★ Nuevo sistema para tu automotora</span>
          <img src="{{ asset('img/logo-gestion-automotriz.png') }}" alt="Gestión Automotriz" class="gsa-logo" width="440" height="130" loading="lazy">
          <h2>¿Buscas un sistema para tu automotora? ¡Lo tenemos!</h2>
          <p>Control total de tu automotora, en un solo lugar.</p>
          <a href="{{ $waSistema }}" target="_blank" rel="noopener" class="btn btn-acento promo-boton gsa-boton">Quiero el sistema →</a>
        </div>
        <ul class="gsa-lista">
          <li>
            <span class="gsa-icono" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M5 17h14v-5l-2-5H7l-2 5v5z"/><path d="M5 12h14"/><circle cx="8" cy="15" r="1"/><circle cx="16" cy="15" r="1"/><path d="M6 17v2M18 17v2"/></svg></span>
            <div><strong>Stock y fichas</strong><span>Registro completo de cada vehículo, con fotos y ficha en PDF.</span></div>
          </li>
          <li>
            <span class="gsa-icono" aria-hidden="true"><svg viewBox="0 0 24 24"><rect x="5" y="4" width="14" height="17" rx="2"/><path d="M9 4h6v3H9z"/><path d="M9 13l2 2 4-4"/></svg></span>
            <div><strong>Revisión de negocio</strong><span>Toma, gastos, pagos y contribución de cada venta.</span></div>
          </li>
          <li>
            <span class="gsa-icono" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M4 4v16h16"/><path d="M7 15l4-4 3 3 5-6"/><path d="M15 8h4v4"/></svg></span>
            <div><strong>Ventas y estadísticas</strong><span>Días en stock, vendidos del mes y créditos al día.</span></div>
          </li>
        </ul>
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
