<?php

namespace Tests\Feature;

use App\Models\ArchivoGuardado;
use App\Models\User;
use App\Models\Vehiculo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AutoRutaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
    }

    private function vendedor(array $datos = []): User
    {
        return User::create($datos + [
            'name' => 'Vendedor Prueba',
            'email' => 'vendedor' . uniqid() . '@test.cl',
            'password' => bcrypt('clave12345'),
            'telefono_whatsapp' => '+56911112222',
            'comuna' => 'Osorno',
        ]);
    }

    private function datosAviso(array $cambios = []): array
    {
        return $cambios + [
            'tipo' => 'camioneta',
            'marca' => 'Toyota',
            'modelo' => 'Hilux',
            'anio' => 2020,
            'kilometraje' => '45.000',
            'precio' => '15.500.000',
            'region' => 'Los Lagos',
            'comuna' => 'Puerto Montt',
            'telefonoWhatsapp' => '+56911112222',
            'descripcion' => 'Camioneta en buen estado',
            'fotos' => [UploadedFile::fake()->image('frente.jpg', 1200, 900), UploadedFile::fake()->image('lado.png', 800, 600)],
        ];
    }

    private function aviso(User $usuario, array $datos = []): Vehiculo
    {
        return Vehiculo::create($datos + [
            'user_id' => $usuario->id,
            'estado' => 'activa',
            'tipo' => 'auto',
            'marca' => 'Kia',
            'modelo' => 'Rio',
            'anio' => 2019,
            'precio' => 8000000,
            'kilometraje' => 30000,
            'region' => 'Los Lagos',
            'comuna' => 'Osorno',
            'descripcion' => 'Aviso de prueba',
            'publicado_en' => now(),
            'vence_en' => now()->addDays(90),
        ]);
    }

    public function test_paginas_publicas_cargan(): void
    {
        $this->aviso($this->vendedor());

        foreach (['/', '/vehiculos', '/vehiculos?tipo=auto', '/como-funciona', '/terminos', '/privacidad', '/login', '/register', '/forgot-password', '/vehiculos/nuevos?desde=0'] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_pagina_no_encontrada_en_espanol(): void
    {
        $this->get('/no-existe')->assertNotFound()->assertSee('Página no encontrada');
        $this->get('/vehiculos/999999')->assertNotFound();
    }

    public function test_publicar_requiere_iniciar_sesion(): void
    {
        $this->get('/panel/publicar')->assertRedirect('/login');
    }

    public function test_publicar_aviso_con_fotos(): void
    {
        $usuario = $this->vendedor();

        $this->actingAs($usuario)
            ->postJson('/panel/publicar', $this->datosAviso())
            ->assertOk()
            ->assertJson(['redirect' => route('panel')]);

        $vehiculo = Vehiculo::with('fotos')->firstOrFail();
        $this->assertSame(15500000, (int) $vehiculo->precio);
        $this->assertSame(45000, (int) $vehiculo->kilometraje);
        $this->assertCount(2, $vehiculo->fotos);
        foreach ($vehiculo->fotos as $foto) {
            Storage::disk('public')->assertExists('vehiculos/' . $foto->archivo);
            $this->assertDatabaseHas('archivos_guardados', ['ruta' => 'vehiculos/' . $foto->archivo]);
        }
        $this->get('/vehiculos/' . $vehiculo->id)->assertOk()->assertSee('Hilux')->assertSee('wa.me/56911112222', false);
    }

    public function test_pie_opcional_se_guarda_y_se_muestra(): void
    {
        $usuario = $this->vendedor();

        // Sin pie: el aviso se publica igual y no muestra la etiqueta.
        $this->actingAs($usuario)->postJson('/panel/publicar', $this->datosAviso())->assertOk();
        $sinPie = Vehiculo::latest('id')->first();
        $this->assertNull($sinPie->pie);
        $this->get('/vehiculos/' . $sinPie->id)->assertDontSee('class="tarjeta-pie"', false);

        // Con pie escrito con puntos.
        $this->actingAs($usuario)->postJson('/panel/publicar', $this->datosAviso(['pie' => '3.000.000']))->assertOk();
        $conPie = Vehiculo::latest('id')->first();
        $this->assertSame(3000000, (int) $conPie->pie);
        $this->get('/vehiculos/' . $conPie->id)->assertSee('Pie $3.000.000');
        $this->get('/vehiculos')->assertSee('Pie $3.000.000');

        // El pie no puede ser igual o mayor que el precio.
        $this->actingAs($usuario)->postJson('/panel/publicar', $this->datosAviso(['pie' => '15.500.000']))
            ->assertStatus(422)->assertJsonValidationErrors('pie');
    }

    public function test_visitas_del_auto_se_cuentan_pero_no_se_muestran_al_publico(): void
    {
        $usuario = $this->vendedor();
        $vehiculo = $this->aviso($usuario);
        $vehiculo->update(['vistas' => 1233]);

        // Abrir la ficha suma una visita, pero ni la ficha ni el listado la muestran.
        $this->get('/vehiculos/' . $vehiculo->id)->assertOk()->assertDontSee('1.234 visitas');
        $this->get('/vehiculos')->assertDontSee('1.234 visitas');
        $this->assertSame(1234, $vehiculo->fresh()->vistas);

        // El vendedor sí la ve en su panel.
        $this->actingAs($usuario)->get('/panel')->assertSee('1234 vistas');
    }

    public function test_publicar_sin_fotos_o_con_formato_invalido_falla(): void
    {
        $usuario = $this->vendedor();

        $this->actingAs($usuario)->postJson('/panel/publicar', $this->datosAviso(['fotos' => []]))
            ->assertStatus(422)->assertJsonValidationErrors('fotos');

        $this->actingAs($usuario)->postJson('/panel/publicar', $this->datosAviso(['fotos' => [UploadedFile::fake()->image('animada.gif')]]))
            ->assertStatus(422)->assertJsonValidationErrors('fotos.0');

        $this->assertSame(0, Vehiculo::count());
    }

    public function test_formulario_vacio_muestra_diagnostico(): void
    {
        $this->actingAs($this->vendedor())->postJson('/panel/publicar', [])
            ->assertStatus(422)
            ->assertJsonPath('errors.servidor.0', fn ($m) => str_contains($m, 'no recibió los datos'));
    }

    public function test_sin_tope_de_publicaciones_activas(): void
    {
        $usuario = $this->vendedor();
        foreach (range(1, 10) as $i) {
            $this->aviso($usuario);
        }

        $this->actingAs($usuario)->postJson('/panel/publicar', $this->datosAviso())->assertOk();
        $this->assertSame(11, $usuario->vehiculos()->activos()->count());
    }

    public function test_avisos_vencidos_no_cuentan_ni_se_muestran_y_se_pueden_renovar(): void
    {
        $usuario = $this->vendedor();
        $vencido = $this->aviso($usuario, ['modelo' => 'Vencido', 'vence_en' => now()->subDay()]);
        foreach (range(1, 5) as $i) {
            $this->aviso($usuario);
        }

        $this->get('/vehiculos')->assertDontSee('Kia Vencido');
        $this->get('/vehiculos/' . $vencido->id)->assertOk()->assertSee('ya no está vigente')->assertDontSee('Contactar por WhatsApp');

        // Sin tope de publicaciones: puede renovar aunque tenga varias activas.
        $this->actingAs($usuario)->post('/panel/vehiculos/' . $vencido->id . '/renovar')->assertSessionHas('ok');
        $this->assertTrue($vencido->fresh()->estaVisible());
        $this->get('/vehiculos')->assertSee('Kia Vencido');
    }

    public function test_vendido_oculta_el_contacto(): void
    {
        $usuario = $this->vendedor();
        $vehiculo = $this->aviso($usuario);

        // Mientras está vigente se puede agendar una visita por WhatsApp.
        $this->get('/vehiculos/' . $vehiculo->id)->assertSee('Agendar visita')
            ->assertSee('1. Elige el día')->assertSee('value="' . now('America/Santiago')->addDay()->toDateString() . '"', false)
            ->assertSee('value="09:00"', false)->assertSee('value="19:00"', false);

        $this->actingAs($usuario)->post('/panel/vehiculos/' . $vehiculo->id . '/vendido')->assertRedirect();

        $this->get('/vehiculos/' . $vehiculo->id)->assertSee('ya fue vendido')->assertDontSee('Contactar por WhatsApp')->assertDontSee('Agendar visita');
        $this->get('/vehiculos')->assertDontSee('Kia Rio');
    }

    public function test_agendar_visita_llega_al_vendedor_por_correo_y_panel(): void
    {
        \Illuminate\Support\Facades\Mail::fake();
        $vendedor = $this->vendedor(['email' => 'vendedor@test.cl']);
        $vehiculo = $this->aviso($vendedor, ['marca' => 'Chevrolet', 'modelo' => 'Groove', 'anio' => 2023]);
        $manana = now('America/Santiago')->addDay();

        // Datos inválidos: vuelve a la ficha con los errores y sin guardar nada.
        $this->post("/vehiculos/{$vehiculo->id}/visita", ['fecha' => $manana->copy()->addDays(30)->toDateString(), 'hora' => '08:00', 'nombre' => 'Ana', 'telefono' => '123'])
            ->assertRedirect(route('vehiculos.show', $vehiculo) . '#agendar')
            ->assertSessionHasErrors(['fecha', 'hora', 'telefono_normalizado'], null, 'visita');
        $this->assertDatabaseCount('solicitudes_visita', 0);

        // Solicitud válida: se guarda, se avisa por correo y la ficha muestra la confirmación.
        $this->post("/vehiculos/{$vehiculo->id}/visita", ['fecha' => $manana->toDateString(), 'hora' => '15:00', 'nombre' => 'Ana Soto', 'telefono' => '9 8765 4321'])
            ->assertRedirect(route('vehiculos.show', $vehiculo) . '#agendar')->assertSessionHas('visita_ok');
        $this->assertDatabaseHas('solicitudes_visita', ['vehiculo_id' => $vehiculo->id, 'user_id' => $vendedor->id, 'nombre' => 'Ana Soto', 'telefono' => '56987654321', 'hora' => '15:00', 'estado' => 'pendiente']);
        \Illuminate\Support\Facades\Mail::assertSent(\App\Mail\SolicitudVisitaRecibida::class, fn ($m) => $m->hasTo('vendedor@test.cl') && str_contains($m->envelope()->subject, 'Chevrolet Groove'));
        $this->followingRedirects()->post("/vehiculos/{$vehiculo->id}/visita", ['sitio_web' => 'spam', 'fecha' => 'x'])->assertSee('Solicitud enviada');
        $this->assertDatabaseCount('solicitudes_visita', 1); // el bot no guardó nada

        // En el panel del vendedor aparece con el botón para responder por WhatsApp.
        $solicitud = \App\Models\SolicitudVisita::firstOrFail();
        $this->actingAs($vendedor)->get('/panel')->assertSee('Solicitudes de visita')->assertSee('Ana Soto')
            ->assertSee('https://wa.me/56987654321?text=', false);

        // Otro usuario no puede tocarla; el vendedor la marca como atendida y desaparece de pendientes.
        $this->actingAs($this->vendedor())->post("/panel/visitas/{$solicitud->id}/atendida")->assertForbidden();
        $this->actingAs($vendedor)->post("/panel/visitas/{$solicitud->id}/atendida")->assertRedirect(route('panel'));
        $this->assertSame('atendida', $solicitud->fresh()->estado);
        $this->actingAs($vendedor)->get('/panel')->assertDontSee('Solicitudes de visita');
    }

    public function test_editar_aviso_propio_y_no_ajeno(): void
    {
        $dueno = $this->vendedor();
        $otro = $this->vendedor();
        $this->actingAs($dueno)->postJson('/panel/publicar', $this->datosAviso())->assertOk();
        $vehiculo = Vehiculo::firstOrFail();

        $this->actingAs($otro)->get('/panel/vehiculos/' . $vehiculo->id . '/editar')->assertForbidden();
        $this->actingAs($otro)->putJson('/panel/vehiculos/' . $vehiculo->id, $this->datosAviso(['fotos' => []]))->assertForbidden();

        $this->actingAs($dueno)->get('/panel/vehiculos/' . $vehiculo->id . '/editar')->assertOk()->assertSee('Guardar cambios');
        $this->actingAs($dueno)
            ->putJson('/panel/vehiculos/' . $vehiculo->id, $this->datosAviso(['precio' => '14.000.000', 'fotos' => [UploadedFile::fake()->image('nueva.jpg')]]))
            ->assertOk();

        $this->assertSame(14000000, (int) $vehiculo->fresh()->precio);
        $this->assertCount(3, $vehiculo->fresh()->fotos);
    }

    public function test_eliminar_fotos_pero_nunca_la_ultima(): void
    {
        $usuario = $this->vendedor();
        $this->actingAs($usuario)->postJson('/panel/publicar', $this->datosAviso())->assertOk();
        $vehiculo = Vehiculo::with('fotos')->firstOrFail();
        [$primera, $segunda] = $vehiculo->fotos;

        $this->actingAs($this->vendedor())->deleteJson("/panel/vehiculos/{$vehiculo->id}/fotos/{$primera->id}")->assertForbidden();

        $this->actingAs($usuario)->deleteJson("/panel/vehiculos/{$vehiculo->id}/fotos/{$primera->id}")->assertOk();
        Storage::disk('public')->assertMissing('vehiculos/' . $primera->archivo);
        $this->assertDatabaseMissing('archivos_guardados', ['ruta' => 'vehiculos/' . $primera->archivo]);

        $this->actingAs($usuario)->deleteJson("/panel/vehiculos/{$vehiculo->id}/fotos/{$segunda->id}")->assertStatus(422);
        $this->assertCount(1, $vehiculo->fresh()->fotos);
    }

    public function test_fotos_se_sirven_desde_el_respaldo_si_el_disco_se_borra(): void
    {
        $usuario = $this->vendedor();
        $this->actingAs($usuario)->postJson('/panel/publicar', $this->datosAviso())->assertOk();
        $foto = Vehiculo::with('fotos')->firstOrFail()->fotos->first();

        $this->get('/media/vehiculos/' . $foto->archivo)->assertOk();

        Storage::disk('public')->delete('vehiculos/' . $foto->archivo);
        $respuesta = $this->get('/media/vehiculos/' . $foto->archivo);
        $respuesta->assertOk();
        $this->assertStringStartsWith('image/', $respuesta->headers->get('Content-Type'));

        $this->get('/media/vehiculos/no-existe.jpg')->assertNotFound();
        $this->get('/media/otra-carpeta/archivo.jpg')->assertNotFound();
    }

    public function test_home_no_repite_avisos_entre_ultimos_y_destacados(): void
    {
        $usuario = $this->vendedor();
        foreach (range(1, 10) as $i) {
            $this->aviso($usuario, ['modelo' => 'Modelo' . $i, 'publicado_en' => now()->addMinutes($i), 'vistas' => $i]);
        }

        $html = $this->get('/')->assertOk()->getContent();
        preg_match_all('/tarjeta-titulo">([^<]+)/', $html, $titulos);
        $this->assertSame(count($titulos[1]), count(array_unique($titulos[1])));
    }

    public function test_cuenta_cambia_datos_y_contrasena(): void
    {
        $usuario = $this->vendedor();

        $this->actingAs($usuario)->put('/panel/cuenta', [
            'name' => 'Nuevo Nombre', 'email' => 'nuevo@test.cl', 'telefono' => '+56 9 8888 7777', 'ciudad' => 'Puerto Varas',
        ])->assertSessionHas('ok');
        $this->assertDatabaseHas('users', ['id' => $usuario->id, 'name' => 'Nuevo Nombre', 'telefono_whatsapp' => '+56988887777', 'comuna' => 'Puerto Varas']);

        $this->actingAs($usuario)->put('/panel/cuenta/clave', [
            'clave_actual' => 'incorrecta', 'password' => 'nuevaClave123', 'password_confirmation' => 'nuevaClave123',
        ])->assertSessionHasErrorsIn('clave', 'clave_actual');

        $this->actingAs($usuario)->put('/panel/cuenta/clave', [
            'clave_actual' => 'clave12345', 'password' => 'nuevaClave123', 'password_confirmation' => 'nuevaClave123',
        ])->assertSessionHas('ok');
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('nuevaClave123', $usuario->fresh()->password));
    }

    public function test_admin_edita_sube_y_elimina_autos_de_cualquier_vendedor(): void
    {
        $vendedor = $this->vendedor(['telefono_whatsapp' => '+56933334444']);
        $this->actingAs($vendedor)->get('/admin/vehiculos/nuevo')->assertForbidden();

        $admin = User::where('usuario', 'cesar')->firstOrFail();
        $telefonoAdmin = $admin->telefono_whatsapp;
        $this->actingAs($admin)->get('/admin/vehiculos/nuevo')->assertOk()->assertSee('Publicar a nombre de')->assertSee('Vendedor Prueba');

        // Sube un auto a nombre del vendedor.
        $this->actingAs($admin)
            ->postJson('/admin/vehiculos', $this->datosAviso(['publicarComo' => $vendedor->id, 'telefonoWhatsapp' => '+56955556666']))
            ->assertOk()->assertJson(['redirect' => route('admin.vehiculos.index')]);
        $vehiculo = Vehiculo::firstOrFail();
        $this->assertSame($vendedor->id, (int) $vehiculo->user_id);
        $this->assertSame('+56955556666', $vendedor->fresh()->telefono_whatsapp);

        // Edita el aviso ajeno sin tocar los datos de contacto del admin.
        $this->actingAs($admin)->get('/admin/vehiculos')->assertSee('Editar');
        $this->actingAs($admin)->get("/admin/vehiculos/{$vehiculo->id}/editar")->assertOk()->assertSee('Guardar cambios')->assertSee('+56955556666');
        $this->actingAs($admin)
            ->putJson("/admin/vehiculos/{$vehiculo->id}", $this->datosAviso(['precio' => '9.990.000', 'fotos' => [], 'telefonoWhatsapp' => '+56955556666']))
            ->assertOk();
        $this->assertSame(9990000, (int) $vehiculo->fresh()->precio);
        $this->assertSame($telefonoAdmin, $admin->fresh()->telefono_whatsapp);

        $primera = $vehiculo->fotos()->first();
        $this->actingAs($admin)->deleteJson("/panel/vehiculos/{$vehiculo->id}/fotos/{$primera->id}")->assertOk();

        $this->actingAs($admin)->delete("/admin/vehiculos/{$vehiculo->id}")->assertSessionHas('ok');
        $this->assertNull($vehiculo->fresh());
    }

    public function test_ticket_premium_pone_el_auto_primero_con_etiqueta(): void
    {
        $vendedor = $this->vendedor();
        $antiguo = $this->aviso($vendedor, ['marca' => 'Lada', 'modelo' => 'Niva', 'publicado_en' => now()->subDays(10)]);
        $this->aviso($vendedor, ['marca' => 'Kia', 'modelo' => 'Rio', 'publicado_en' => now()]);

        // Un cliente no puede marcar Premium.
        $this->actingAs($vendedor)->post('/admin/vehiculos/' . $antiguo->id . '/premium', ['premium' => 1])->assertForbidden();
        $this->assertFalse((bool) $antiguo->fresh()->premium);

        $admin = User::where('usuario', 'cesar')->firstOrFail();
        $this->actingAs($admin)->get('/admin/vehiculos')->assertOk()->assertSee('Lada Niva')->assertSee('Kia Rio');

        $this->actingAs($admin)->post('/admin/vehiculos/' . $antiguo->id . '/premium', ['premium' => 1])->assertSessionHas('ok');
        $this->assertTrue($antiguo->fresh()->premium);

        // El Premium (más antiguo) queda primero en el listado y en el inicio, con su etiqueta.
        $this->get('/vehiculos')->assertSeeInOrder(['Lada Niva', 'Kia Rio'])->assertSee('★ Premium');
        $this->get('/')->assertSeeInOrder(['Lada Niva', 'Kia Rio']);
        $this->get('/vehiculos/' . $antiguo->id)->assertSee('★ Premium');
        $this->actingAs($admin)->get('/admin/vehiculos?filtro=premium')->assertSee('Lada Niva')->assertDontSee('Kia Rio');

        // Quitar el ticket lo devuelve a su lugar.
        $this->actingAs($admin)->post('/admin/vehiculos/' . $antiguo->id . '/premium', ['premium' => 0])->assertSessionHas('ok');
        $this->assertFalse($antiguo->fresh()->premium);
        $this->get('/vehiculos')->assertSeeInOrder(['Kia Rio', 'Lada Niva'])->assertDontSee('★ Premium');
    }

    public function test_espacio_publicitario_vacio_invita_al_rubro_automotriz(): void
    {
        $this->get('/vehiculos')->assertSee('Agrégate gratis si eres del rubro automotriz');
    }

    public function test_seo_paginas_por_comuna_de_los_lagos(): void
    {
        $vendedor = $this->vendedor();
        $this->aviso($vendedor, ['modelo' => 'EnOsorno', 'comuna' => 'Osorno']);
        $this->aviso($vendedor, ['modelo' => 'EnCastro', 'comuna' => 'Castro']);

        $this->get('/autos-usados/osorno')->assertOk()
            ->assertSee('<title>Autos usados en venta en Osorno · AutoRuta</title>', false)
            ->assertSeeInOrder(['<h1>', 'Autos usados en venta en Osorno', '</h1>'], false)
            ->assertSee('Kia EnOsorno')->assertDontSee('Kia EnCastro')
            ->assertSee('<link rel="canonical" href="' . url('/autos-usados/osorno') . '">', false);
        $this->get('/autos-usados/region-de-los-lagos')->assertOk()->assertSee('Kia EnOsorno')->assertSee('Kia EnCastro');
        $this->get('/autos-usados/rio-negro')->assertOk();
        $this->get('/autos-usados/santiago')->assertNotFound();

        // El listado filtrado por comuna apunta a la página de la comuna; las búsquedas libres no se indexan.
        $this->get('/vehiculos?region=Los+Lagos&comuna=Osorno')->assertSee('<link rel="canonical" href="' . url('/autos-usados/osorno') . '">', false);
        $this->get('/vehiculos?q=kia')->assertSee('<meta name="robots" content="noindex, follow">', false);
        $this->get('/vehiculos')->assertSee('<meta name="robots" content="index, follow">', false);
    }

    public function test_seo_ficha_sitemap_robots_y_paginas_de_vender_y_publicidad(): void
    {
        $aviso = $this->aviso($this->vendedor(), ['comuna' => 'Puerto Varas']);

        $this->get('/vehiculos/' . $aviso->id)
            ->assertSee('"@type":"Car"', false)
            ->assertSee('"priceCurrency":"CLP"', false)
            ->assertSee('Kia Rio 2019 usado en venta en Puerto Varas, Región de Los Lagos.', false);

        $this->get('/sitemap.xml')->assertOk()
            ->assertHeader('Content-Type', 'application/xml; charset=UTF-8')
            ->assertSee(url('/vehiculos/' . $aviso->id), false)
            ->assertSee(url('/autos-usados/puerto-montt'), false)
            ->assertSee(url('/publicidad-automotriz'), false);

        $this->get('/robots.txt')->assertOk()->assertSee('Disallow: /admin')->assertSee('Sitemap: ' . url('/sitemap.xml'));

        $this->get('/vender-mi-auto')->assertOk()->assertSee('Vende tu auto gratis')->assertSee('"@type":"FAQPage"', false);
        $this->get('/publicidad-automotriz')->assertOk()->assertSee('Agrégate gratis si eres del rubro automotriz')->assertSee('"@type":"FAQPage"', false);
        $this->get('/')->assertSee('"@type":"Organization"', false)->assertSee(url('/autos-usados/osorno'), false);

        // Los datos estructurados deben ser JSON válido o Google los ignora.
        foreach (['/', '/vehiculos/' . $aviso->id, '/vender-mi-auto', '/publicidad-automotriz'] as $url) {
            preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $this->get($url)->getContent(), $bloques);
            $this->assertNotEmpty($bloques[1], $url);
            foreach ($bloques[1] as $json) {
                $this->assertIsArray(json_decode($json, true), "JSON-LD inválido en $url");
            }
        }
    }

    public function test_avisos_se_intercalan_por_automotora(): void
    {
        $a = $this->vendedor();
        $b = $this->vendedor();
        // La automotora A publicó 3 seguidos, después B publicó 2.
        $this->aviso($a, ['modelo' => 'A1', 'publicado_en' => now()->subMinutes(5)]);
        $this->aviso($a, ['modelo' => 'A2', 'publicado_en' => now()->subMinutes(4)]);
        $this->aviso($a, ['modelo' => 'A3', 'publicado_en' => now()->subMinutes(3)]);
        $this->aviso($b, ['modelo' => 'B1', 'publicado_en' => now()->subMinutes(2)]);
        $this->aviso($b, ['modelo' => 'B2', 'publicado_en' => now()->subMinutes(1)]);

        $orden = ['Kia B2', 'Kia A3', 'Kia B1', 'Kia A2', 'Kia A1'];
        $this->get('/vehiculos')->assertSeeInOrder($orden);
        $this->get('/')->assertSeeInOrder($orden);

        // Ordenar por precio respeta el precio, no intercala.
        Vehiculo::where('modelo', 'A1')->update(['precio' => 1000]);
        $this->get('/vehiculos?orden=precio_asc')->assertSeeInOrder(['Kia A1', 'Kia B2']);
    }

    public function test_popup_del_inicio_se_administra_desde_admin(): void
    {
        $this->actingAs($this->vendedor())->get('/admin/popup')->assertForbidden();
        $this->get('/')->assertDontSee('id="popup-inicio"', false);

        $admin = User::where('usuario', 'cesar')->firstOrFail();
        $this->actingAs($admin)->get('/admin/popup')->assertOk()->assertSee('No hay pop-up');

        // Subir un diseño con enlace: aparece en el inicio y su archivo se puede ver.
        $this->actingAs($admin)->post('/admin/popup', [
            'archivo' => UploadedFile::fake()->image('oferta.jpg', 1080, 1080),
            'link_url' => 'https://autoruta.cl/vehiculos',
        ])->assertSessionHas('ok');
        $popup = \App\Models\Popup::firstOrFail();
        $this->assertSame('imagen', $popup->tipo_medio);
        $this->get('/')->assertSee('id="popup-inicio"', false)->assertSee($popup->url(), false)->assertSee('https://autoruta.cl/vehiculos', false);
        $this->get('/media/popup/' . $popup->archivo)->assertOk();

        // Pausarlo lo oculta del inicio.
        $this->actingAs($admin)->put('/admin/popup/' . $popup->id, ['link_url' => ''])->assertSessionHas('ok');
        $this->assertFalse($popup->fresh()->activo);
        $this->get('/')->assertDontSee('id="popup-inicio"', false);

        // Subir uno nuevo reemplaza al anterior (queda uno solo, activo).
        $this->actingAs($admin)->post('/admin/popup', ['archivo' => UploadedFile::fake()->create('promo.mp4', 500, 'video/mp4')])->assertSessionHas('ok');
        $this->assertSame(1, \App\Models\Popup::count());
        $nuevo = \App\Models\Popup::firstOrFail();
        $this->assertSame('video', $nuevo->tipo_medio);
        $this->assertTrue($nuevo->activo);

        $this->actingAs($admin)->delete('/admin/popup/' . $nuevo->id)->assertSessionHas('ok');
        $this->assertSame(0, \App\Models\Popup::count());
    }

    public function test_admin_protegido_y_funcional(): void
    {
        $cliente = $this->vendedor();
        $this->actingAs($cliente)->get('/admin')->assertForbidden();

        $admin = User::where('usuario', 'cesar')->firstOrFail();
        foreach (['/admin', '/admin/negocios', '/admin/negocios/nuevo', '/admin/portada', '/admin/popup', '/admin/vehiculos', '/admin/usuarios', '/admin/configuracion'] as $url) {
            $this->actingAs($admin)->get($url)->assertOk();
        }

        $this->actingAs($admin)->post('/admin/usuarios/' . $cliente->id . '/clave')->assertSessionHas('clave_temporal');
        $clave = session('clave_temporal')['clave'];
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check($clave, $cliente->fresh()->password));
    }

    public function test_login_con_usuario_admin_y_con_correo(): void
    {
        $this->post('/login', ['email' => 'cesar', 'password' => 'cesar1342'])->assertRedirect(route('panel', absolute: false));
        $this->assertAuthenticated();
        $this->post('/logout');

        $cliente = $this->vendedor(['email' => 'cliente@test.cl']);
        $this->post('/login', ['email' => 'cliente@test.cl', 'password' => 'clave12345']);
        $this->assertAuthenticatedAs($cliente);
    }
    public function test_registro_envia_aviso_al_administrador(): void
    {
        \Illuminate\Support\Facades\Mail::fake();

        $this->post('/register', [
            'name' => 'Cliente Nuevo', 'email' => 'nuevo@cliente.cl', 'telefono' => '+56 9 5555 4444',
            'region' => 'Los Lagos', 'ciudad' => 'Osorno', 'password' => 'clave12345', 'password_confirmation' => 'clave12345',
        ])->assertRedirect(route('panel', absolute: false));

        \Illuminate\Support\Facades\Mail::assertSent(\App\Mail\NuevoUsuarioRegistrado::class, function ($correo) {
            return $correo->hasTo(config('autoruta.correo_notificaciones')) && $correo->usuario->email === 'nuevo@cliente.cl';
        });

        $html = (new \App\Mail\NuevoUsuarioRegistrado(User::where('email', 'nuevo@cliente.cl')->first()))->render();
        $this->assertStringContainsString('Cliente Nuevo', $html);
        $this->assertStringContainsString('+56955554444', $html);
    }

    public function test_registro_pide_region_y_comuna_de_la_lista(): void
    {
        $this->get('/register')->assertOk()->assertSee('Selecciona tu región')->assertSee('Los Lagos');

        // Comuna que no es de la región elegida: se rechaza.
        $this->post('/register', [
            'name' => 'Mal Lugar', 'email' => 'mal@cliente.cl', 'telefono' => '+56 9 5555 1111',
            'region' => 'Los Lagos', 'ciudad' => 'Providencia', 'password' => 'clave12345', 'password_confirmation' => 'clave12345',
        ])->assertSessionHasErrors('ciudad');
        $this->assertGuest();

        $this->post('/register', [
            'name' => 'Buen Lugar', 'email' => 'bien@cliente.cl', 'telefono' => '+56 9 5555 2222',
            'region' => 'Los Lagos', 'ciudad' => 'Puerto Varas', 'password' => 'clave12345', 'password_confirmation' => 'clave12345',
        ])->assertRedirect(route('panel', absolute: false));
        $this->assertDatabaseHas('users', ['email' => 'bien@cliente.cl', 'region' => 'Los Lagos', 'comuna' => 'Puerto Varas']);
    }

    public function test_registro_funciona_aunque_falle_el_correo(): void
    {
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1, 'mail.mailers.smtp.timeout' => 2]);

        $this->post('/register', [
            'name' => 'Sin Correo', 'email' => 'sincorreo@cliente.cl', 'telefono' => '+56 9 5555 3333',
            'region' => 'Los Lagos', 'ciudad' => 'Osorno', 'password' => 'clave12345', 'password_confirmation' => 'clave12345',
        ])->assertRedirect(route('panel', absolute: false));

        $this->assertAuthenticated();
        $this->assertDatabaseHas('users', ['email' => 'sincorreo@cliente.cl']);
    }

    public function test_admin_correo_de_prueba_avisa_si_no_esta_conectado(): void
    {
        $admin = User::where('usuario', 'cesar')->firstOrFail();
        config(['mail.default' => 'log']);
        $this->actingAs($admin)->post('/admin/configuracion/correo-prueba')->assertSessionHas('error');
        $this->actingAs($admin)->get('/admin/configuracion')->assertSee('No conectado');
    }
    public function test_banners_de_publicidad_con_link_y_contador_de_clics(): void
    {
        $admin = User::where('usuario', 'cesar')->firstOrFail();
        $negocio = \App\Models\Anunciante::create(['nombre_negocio' => 'Taller Sur', 'rubro' => 'taller', 'descripcion' => '', 'estado' => 'activo', 'publicado_en' => now()]);

        // Link sin https:// se completa solo; links peligrosos se rechazan.
        $this->actingAs($admin)->post("/admin/negocios/{$negocio->id}/banners", [
            'tipoMedio' => 'imagen', 'posicion' => 'superior', 'linkUrl' => 'javascript:alert(1)', 'archivo' => UploadedFile::fake()->image('b.jpg', 728, 90),
        ])->assertSessionHasErrors('linkUrl');
        $this->actingAs($admin)->post("/admin/negocios/{$negocio->id}/banners", [
            'tipoMedio' => 'imagen', 'posicion' => 'superior', 'linkUrl' => 'www.tallersur.cl', 'archivo' => UploadedFile::fake()->image('b.jpg', 728, 90),
        ])->assertSessionHas('ok');
        $banner = $negocio->banners()->firstOrFail();
        $this->assertSame('https://www.tallersur.cl', $banner->link_url);

        // En la web el banner apunta a la ruta que cuenta el clic.
        auth()->logout();
        $this->get('/')->assertSee(route('publicidad.clic', $banner), false);
        // Al sitio del anunciante llega marcado como visita desde AutoRuta (utm_source=autoruta).
        $webMarcada = 'https://www.tallersur.cl/?utm_source=autoruta&utm_medium=banner&utm_campaign=publicidad';
        $this->get(route('publicidad.clic', $banner))->assertRedirect($webMarcada);
        $this->get(route('publicidad.clic', $banner))->assertRedirect($webMarcada);
        $this->assertSame(2, $banner->fresh()->clics);

        // El admin puede cambiar el link y sus propios clics no cuentan.
        // A WhatsApp llega con el mensaje "Hola, vi tu anuncio en AutoRuta...".
        $this->actingAs($admin)->put("/admin/negocios/{$negocio->id}/banners/{$banner->id}", ['linkUrl' => 'https://wa.me/56912345678', 'posicion' => 'inferior'])->assertSessionHas('ok');
        $this->actingAs($admin)->get(route('publicidad.clic', $banner))
            ->assertRedirect('https://wa.me/56912345678?text=' . rawurlencode('Hola, vi tu anuncio en AutoRuta y quiero más información.'));
        $this->assertSame(2, $banner->fresh()->clics);
        $this->actingAs($admin)->get('/admin/negocios')->assertOk()->assertSee('Taller Sur');
        $this->actingAs($admin)->get("/admin/negocios/{$negocio->id}")->assertOk()->assertSee('2 clics');

        // Si el WhatsApp ya traía un mensaje, se le antepone el origen; si ya nombra AutoRuta, no se repite.
        $this->assertSame('https://wa.me/569?text=' . rawurlencode('Hola, vi tu anuncio en AutoRuta. Quiero cotizar'),
            \App\Models\AnuncianteBanner::marcarOrigen('https://wa.me/569?text=Quiero%20cotizar'));
        $this->assertSame('https://wa.me/569?text=' . rawurlencode('Vengo de AutoRuta'),
            \App\Models\AnuncianteBanner::marcarOrigen('https://wa.me/569?text=Vengo%20de%20AutoRuta'));
        // Links al propio sitio no se tocan.
        $this->assertSame(url('/vehiculos'), \App\Models\AnuncianteBanner::marcarOrigen(url('/vehiculos')));
    }

    public function test_logo_encima_de_cualquier_banner_de_publicidad(): void
    {
        $admin = User::where('usuario', 'cesar')->firstOrFail();
        $negocio = \App\Models\Anunciante::create(['nombre_negocio' => 'Automotora Norte', 'rubro' => 'otro', 'descripcion' => '', 'estado' => 'activo', 'publicado_en' => now()]);

        // Un video subido dejando "Imagen" seleccionado también guarda el logo.
        $this->actingAs($admin)->post("/admin/negocios/{$negocio->id}/banners", [
            'tipoMedio' => 'imagen', 'posicion' => 'slider_1',
            'archivo' => UploadedFile::fake()->create('auto.mp4', 500, 'video/mp4'),
            'logo' => UploadedFile::fake()->image('logo.png', 300, 100),
        ])->assertSessionHasNoErrors()->assertSessionHas('ok');
        $video = $negocio->banners()->firstOrFail();
        $this->assertSame('video', $video->tipo_medio);
        $this->assertNotNull($video->logo);

        // En una imagen con versión celular el logo se ve en la web (escritorio y celular).
        $imagen = $negocio->banners()->create(['tipo_medio' => 'imagen', 'archivo' => 'lat.jpg', 'archivo_movil' => 'latm.jpg', 'tipo_movil' => 'imagen', 'posicion' => 'lateral_derecho']);
        $this->actingAs($admin)->put("/admin/negocios/{$negocio->id}/banners/{$imagen->id}", [
            'posicion' => 'lateral_derecho', 'logo' => UploadedFile::fake()->image('logo2.png', 300, 100),
        ])->assertSessionHas('ok');
        $imagen->refresh();
        $this->assertNotNull($imagen->urlLogo());

        auth()->logout();
        $html = $this->get('/')->assertOk()->assertSee($video->urlLogo(), false)->getContent();
        $this->assertGreaterThanOrEqual(2, substr_count($html, $imagen->urlLogo()));

        // Se puede quitar.
        $this->actingAs($admin)->put("/admin/negocios/{$negocio->id}/banners/{$imagen->id}", ['posicion' => 'lateral_derecho', 'quitarLogo' => '1'])->assertSessionHas('ok');
        $this->assertNull($imagen->fresh()->logo);
    }

    public function test_publicidad_sin_link_se_muestra_sin_clic(): void
    {
        $admin = User::where('usuario', 'cesar')->firstOrFail();
        $negocio = \App\Models\Anunciante::create(['nombre_negocio' => 'Repuestos Sur', 'rubro' => 'repuestos', 'descripcion' => '', 'estado' => 'activo', 'publicado_en' => now()]);

        // Se puede subir sin link.
        $this->actingAs($admin)->post("/admin/negocios/{$negocio->id}/banners", [
            'tipoMedio' => 'imagen', 'posicion' => 'superior', 'linkUrl' => '', 'archivo' => UploadedFile::fake()->image('b.jpg', 728, 90),
        ])->assertSessionHasNoErrors()->assertSessionHas('ok');
        $banner = $negocio->banners()->firstOrFail();
        $this->assertNull($banner->link_url);
        $this->actingAs($admin)->get("/admin/negocios/{$negocio->id}")->assertSee('Sin link: solo se muestra')->assertDontSee('Probar link');

        // En la web se ve el banner pero sin enlace, y la ruta de clic no redirige a ningún lado.
        auth()->logout();
        $this->get('/')->assertSee($banner->url(), false)->assertDontSee(route('publicidad.clic', $banner), false);
        $this->get(route('publicidad.clic', $banner))->assertNotFound();

        // Se le puede agregar un link después, y también quitárselo.
        $this->actingAs($admin)->put("/admin/negocios/{$negocio->id}/banners/{$banner->id}", ['linkUrl' => 'www.repuestossur.cl', 'posicion' => 'superior'])->assertSessionHas('ok');
        $this->assertSame('https://www.repuestossur.cl', $banner->fresh()->link_url);
        $this->actingAs($admin)->put("/admin/negocios/{$negocio->id}/banners/{$banner->id}", ['linkUrl' => '', 'posicion' => 'superior'])->assertSessionHas('ok');
        $this->assertNull($banner->fresh()->link_url);
    }
    public function test_logo_de_automotora_lo_decide_cada_usuario(): void
    {
        $usuario = $this->vendedor();
        $vehiculo = $this->aviso($usuario);

        $this->actingAs($usuario)->post('/panel/cuenta/logo', ['logo' => UploadedFile::fake()->create('logo.gif', 10, 'image/gif')])
            ->assertSessionHasErrorsIn('logo', 'logo');

        $this->actingAs($usuario)->post('/panel/cuenta/logo', [
            'nombre_comercial' => 'Automotora Sur', 'mostrar_logo' => '1', 'logo' => UploadedFile::fake()->image('logo.png', 1200, 1200),
        ])->assertSessionHas('ok');
        $usuario->refresh();
        $this->assertNotNull($usuario->logo);
        Storage::disk('public')->assertExists('logos/' . $usuario->logo);
        [$ancho, $alto] = getimagesizefromstring(Storage::disk('public')->get('logos/' . $usuario->logo));
        $this->assertLessThanOrEqual(400, max($ancho, $alto));

        $this->get('/vehiculos')->assertSee('tarjeta-logo', false)->assertSee('/media/logos/' . $usuario->logo, false);
        $this->get('/vehiculos/' . $vehiculo->id)->assertSee('Automotora Sur')->assertSee('vendedor-logo', false);
        $this->get('/media/logos/' . $usuario->logo)->assertOk();

        // Desmarcar la casilla oculta el logo sin borrarlo.
        $this->actingAs($usuario)->post('/panel/cuenta/logo', ['nombre_comercial' => 'Automotora Sur'])->assertSessionHas('ok');
        $this->get('/vehiculos')->assertDontSee('tarjeta-logo', false);
        $this->assertNotNull($usuario->fresh()->logo);

        // Quitar el logo lo elimina.
        $archivo = $usuario->fresh()->logo;
        $this->actingAs($usuario)->delete('/panel/cuenta/logo')->assertSessionHas('ok');
        $this->assertNull($usuario->fresh()->logo);
        Storage::disk('public')->assertMissing('logos/' . $archivo);
    }
    public function test_banners_laterales_tambien_se_muestran_en_celular(): void
    {
        $negocio = \App\Models\Anunciante::create(['nombre_negocio' => 'Lateral', 'rubro' => 'taller', 'descripcion' => '', 'estado' => 'activo', 'publicado_en' => now()]);
        $banner = $negocio->banners()->create(['tipo_medio' => 'imagen', 'archivo' => 'lat.jpg', 'link_url' => 'https://ejemplo.cl', 'posicion' => 'lateral_derecho_2']);

        // Sin avisos: una sola franja "Publicita aquí" al final, sin recuadros vacíos.
        $vacio = $this->get('/vehiculos')->getContent();
        $this->assertSame(1, substr_count($vacio, 'class="laterales-movil"'));
        $banner->delete();
        $sinAvisos = $this->get('/')->getContent();
        $this->assertSame(1, substr_count($sinAvisos, 'class="laterales-movil"'));
        $this->assertStringContainsString('Publicita aquí', $sinAvisos);

        // Un aviso solo vertical (sin versión celular) no aparece en celular.
        $soloVertical = $negocio->banners()->create(['tipo_medio' => 'imagen', 'archivo' => 'v.jpg', 'link_url' => 'https://ejemplo.cl', 'posicion' => 'lateral_derecho']);
        $this->assertStringContainsString('Publicita aquí', $this->get('/')->getContent());
        $this->assertSame(1, substr_count($this->get('/')->getContent(), route('publicidad.clic', $soloVertical)));
        $soloVertical->delete();

        // Con avisos con versión celular: una sola sección al final con todos, intercalando izquierdo y derecho.
        $der2 = $negocio->banners()->create(['tipo_medio' => 'imagen', 'archivo' => 'd2.jpg', 'archivo_movil' => 'd2m.jpg', 'tipo_movil' => 'imagen', 'link_url' => 'https://ejemplo.cl', 'posicion' => 'lateral_derecho_2']);
        $izq1 = $negocio->banners()->create(['tipo_medio' => 'imagen', 'archivo' => 'i1.jpg', 'archivo_movil' => 'i1m.jpg', 'tipo_movil' => 'imagen', 'link_url' => 'https://ejemplo.cl', 'posicion' => 'lateral_izquierdo']);
        $html = $this->get('/')->assertOk()->getContent();
        $this->assertSame(1, substr_count($html, 'class="laterales-movil"'));
        $this->assertSame(2, substr_count($html, 'class="slider-pub-slide"'));
        $this->assertStringNotContainsString('Publicita aquí', $html);
        $inicioMovil = strpos($html, 'class="laterales-movil"');
        $movil = substr($html, $inicioMovil, strpos($html, '</main>', $inicioMovil) - $inicioMovil);
        $this->assertLessThan(strpos($movil, route('publicidad.clic', $der2)), strpos($movil, route('publicidad.clic', $izq1)));
        // La sección de celular va después del contenido de la página (al final).
        $this->assertGreaterThan(strpos($html, 'Últimos publicados'), strpos($html, 'class="laterales-movil"'));
        // Cada banner está en el costado (pantallas grandes) y en la sección de celular.
        $this->assertSame(2, substr_count($html, route('publicidad.clic', $der2)));
    }

    public function test_banner_de_video_con_logo_encima(): void
    {
        $admin = User::where('usuario', 'cesar')->firstOrFail();
        $negocio = \App\Models\Anunciante::create(['nombre_negocio' => 'La Colonia', 'rubro' => 'taller', 'descripcion' => '', 'estado' => 'activo', 'publicado_en' => now()]);

        // Video + logo: el logo se muestra encima del video.
        $this->actingAs($admin)->post("/admin/negocios/{$negocio->id}/banners", [
            'tipoMedio' => 'video', 'posicion' => 'lateral_izquierdo', 'linkUrl' => 'www.lacolonia.cl',
            'archivo' => UploadedFile::fake()->create('promo.mp4', 500, 'video/mp4'),
            'logo' => UploadedFile::fake()->image('logo.png', 300, 120),
        ])->assertSessionHas('ok');
        $video = $negocio->banners()->where('posicion', 'lateral_izquierdo')->firstOrFail();
        $this->assertNotNull($video->logo);
        Storage::disk('public')->assertExists('negocios/' . $video->logo);
        $this->get('/')->assertSee('class="banner-logo"', false)->assertSee($video->urlLogo(), false);

        // Imagen: también puede llevar logo encima.
        $this->actingAs($admin)->post("/admin/negocios/{$negocio->id}/banners", [
            'tipoMedio' => 'imagen', 'posicion' => 'lateral_derecho', 'linkUrl' => 'www.lacolonia.cl',
            'archivo' => UploadedFile::fake()->image('diseno.png', 320, 1200),
        ])->assertSessionHas('ok');
        $this->assertNull($negocio->banners()->where('posicion', 'lateral_derecho')->firstOrFail()->logo);

        // El admin puede quitar el logo del video; el archivo se borra.
        $archivoLogo = $video->logo;
        $this->actingAs($admin)->put("/admin/negocios/{$negocio->id}/banners/{$video->id}", [
            'linkUrl' => 'www.lacolonia.cl', 'posicion' => 'lateral_izquierdo', 'quitarLogo' => '1',
        ])->assertSessionHas('ok');
        $this->assertNull($video->fresh()->logo);
        Storage::disk('public')->assertMissing('negocios/' . $archivoLogo);
        $this->get('/')->assertDontSee('class="banner-logo"', false);
    }

    public function test_archivo_de_banner_en_trozos_y_formatos_de_video(): void
    {
        $admin = User::where('usuario', 'cesar')->firstOrFail();
        $negocio = \App\Models\Anunciante::create(['nombre_negocio' => 'Trozos', 'rubro' => 'taller', 'descripcion' => '', 'estado' => 'activo', 'publicado_en' => now()]);

        // AVI no se puede mostrar en la web: se rechaza con un mensaje claro.
        $this->actingAs($admin)->post("/admin/negocios/{$negocio->id}/banners", [
            'tipoMedio' => 'video', 'posicion' => 'superior', 'linkUrl' => 'www.trozos.cl',
            'archivo' => UploadedFile::fake()->create('clip.avi', 500, 'video/x-msvideo'),
        ])->assertSessionHasErrors('archivo');

        // MOV de iPhone se acepta y, aunque quede "Imagen" seleccionado, se guarda como video.
        $this->actingAs($admin)->post("/admin/negocios/{$negocio->id}/banners", [
            'tipoMedio' => 'imagen', 'posicion' => 'superior', 'linkUrl' => 'www.trozos.cl',
            'archivo' => UploadedFile::fake()->create('iphone.mov', 500, 'video/quicktime'),
        ])->assertSessionHas('ok');
        $this->assertSame('video', $negocio->banners()->where('posicion', 'superior')->firstOrFail()->tipo_medio);

        // Un MP4 de ~2,5 MB enviado en 3 trozos de 1 MB, como lo hace el navegador.
        $video = "\x00\x00\x00\x18ftypmp42\x00\x00\x00\x00mp42isom" . str_repeat("\x00", 2_500_000);
        $subida = (string) \Illuminate\Support\Str::uuid();
        foreach (str_split($video, 1024 * 1024) as $i => $parte) {
            $this->actingAs($admin)->post('/admin/banners/trozo', ['subida' => $subida, 'indice' => $i, 'trozo' => UploadedFile::fake()->createWithContent('trozo', $parte)])
                ->assertOk()->assertJson(['ok' => true]);
        }

        // Si falta un trozo, se avisa en vez de guardar un video roto.
        $datos = ['tipoMedio' => 'video', 'posicion' => 'inferior', 'linkUrl' => 'www.trozos.cl', 'archivo_subida' => $subida, 'archivo_nombre' => 'clip.mp4'];
        $this->actingAs($admin)->post("/admin/negocios/{$negocio->id}/banners", $datos + ['archivo_total' => 4])->assertSessionHasErrors('archivo');
        $this->actingAs($admin)->post("/admin/negocios/{$negocio->id}/banners", $datos + ['archivo_total' => 3])->assertSessionHasNoErrors()->assertSessionHas('ok');

        $banner = $negocio->banners()->where('posicion', 'inferior')->firstOrFail();
        $this->assertSame('video', $banner->tipo_medio);
        $this->assertSame(strlen($video), Storage::disk('public')->size('negocios/' . $banner->archivo));
        $this->assertSame(0, ArchivoGuardado::where('ruta', 'like', 'trozos/%')->count());

        // Sin sesión de admin no se pueden subir trozos.
        auth()->logout();
        $this->post('/admin/banners/trozo', ['subida' => $subida, 'indice' => 0, 'trozo' => UploadedFile::fake()->create('t', 10)])->assertRedirect();
    }

    public function test_slider_publicitario_del_inicio(): void
    {
        // Sin avisos: se muestra la invitación a publicar.
        $this->get('/')->assertSee('¿Buscas un sistema para tu automotora? ¡Lo tenemos!')->assertDontSee('data-slider-pub', false)
            ->assertSee('logo-gestion-automotriz.png', false)->assertDontSee('¿Tienes un vehículo para vender?');

        $negocio = \App\Models\Anunciante::create(['nombre_negocio' => 'Slider', 'rubro' => 'taller', 'descripcion' => '', 'estado' => 'activo', 'publicado_en' => now()]);
        $tercero = $negocio->banners()->create(['tipo_medio' => 'imagen', 'archivo' => 's3.jpg', 'link_url' => 'https://ejemplo.cl', 'posicion' => 'slider_3']);
        $primero = $negocio->banners()->create(['tipo_medio' => 'imagen', 'archivo' => 's1.jpg', 'link_url' => 'https://ejemplo.cl', 'posicion' => 'slider_1']);

        // Con avisos: el slider reemplaza la invitación, en orden de posición, con flechas y puntos.
        $html = $this->get('/')->assertOk()->assertDontSee('¿Buscas un sistema para tu automotora?')->getContent();
        $this->assertSame(2, substr_count($html, 'class="slider-pub-slide"'));
        $this->assertLessThan(strpos($html, route('publicidad.clic', $tercero)), strpos($html, route('publicidad.clic', $primero)));
        $this->assertStringContainsString('slider-pub-flecha', $html);

        // Las 4 posiciones aparecen en el admin para asignarlas.
        $admin = User::where('usuario', 'cesar')->firstOrFail();
        $this->actingAs($admin)->get("/admin/negocios/{$negocio->id}")->assertSee('Slider inicio 4 — 1200 × 330 px');

        // Negocio pausado: vuelve la invitación.
        $negocio->update(['estado' => 'pausado']);
        auth()->logout();
        $this->get('/')->assertSee('¿Buscas un sistema para tu automotora?');
    }

    public function test_banner_con_imagen_y_video_que_se_alternan(): void
    {
        $admin = User::where('usuario', 'cesar')->firstOrFail();
        $negocio = \App\Models\Anunciante::create(['nombre_negocio' => 'La Colonia', 'rubro' => 'taller', 'descripcion' => '', 'estado' => 'activo', 'publicado_en' => now()]);

        // Imagen principal + video como segundo archivo.
        $this->actingAs($admin)->post("/admin/negocios/{$negocio->id}/banners", [
            'tipoMedio' => 'imagen', 'posicion' => 'lateral_izquierdo', 'linkUrl' => 'www.lacolonia.cl',
            'archivo' => UploadedFile::fake()->image('diseno.png', 320, 1200),
            'alterno' => UploadedFile::fake()->create('local.mp4', 500, 'video/mp4'),
            'segundosPrincipal' => '4', 'segundosAlterno' => '8',
        ])->assertSessionHas('ok');
        $banner = $negocio->banners()->firstOrFail();
        $this->assertSame([4, 8], [$banner->segundos_principal, $banner->segundos_alterno]);
        $this->assertSame('imagen', $banner->tipo_medio);
        $this->assertSame('video', $banner->tipo_alterno);
        Storage::disk('public')->assertExists('negocios/' . $banner->archivo_alterno);

        // En la web van los dos superpuestos para alternarse.
        $html = $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('class="banner-alterna"', $html);
        $this->assertStringContainsString($banner->url(), $html);
        $this->assertStringContainsString($banner->urlAlterno(), $html);
        $this->assertStringContainsString('data-segundos="4"', $html);
        $this->assertStringContainsString('data-segundos="8"', $html);

        // Los segundos se pueden cambiar (de 1 a 60).
        $this->actingAs($admin)->put("/admin/negocios/{$negocio->id}/banners/{$banner->id}", [
            'linkUrl' => 'www.lacolonia.cl', 'posicion' => 'lateral_izquierdo', 'segundosAlterno' => '0',
        ])->assertSessionHasErrors('segundosAlterno');
        $this->actingAs($admin)->put("/admin/negocios/{$negocio->id}/banners/{$banner->id}", [
            'linkUrl' => 'www.lacolonia.cl', 'posicion' => 'lateral_izquierdo', 'segundosPrincipal' => '2', 'segundosAlterno' => '10',
        ])->assertSessionHas('ok');
        $this->assertSame([2, 10], [$banner->fresh()->segundos_principal, $banner->fresh()->segundos_alterno]);

        // Cambiar el segundo archivo por otro subido en trozos (como lo hace el navegador).
        $subida = (string) \Illuminate\Support\Str::uuid();
        $this->actingAs($admin)->post('/admin/banners/trozo', ['subida' => $subida, 'indice' => 0, 'trozo' => UploadedFile::fake()->createWithContent('trozo', UploadedFile::fake()->image('otra.png', 320, 1200)->get())])->assertOk();
        $anterior = $banner->archivo_alterno;
        $this->actingAs($admin)->put("/admin/negocios/{$negocio->id}/banners/{$banner->id}", [
            'linkUrl' => 'www.lacolonia.cl', 'posicion' => 'lateral_izquierdo',
            'alterno_subida' => $subida, 'alterno_total' => 1, 'alterno_nombre' => 'otra.png',
        ])->assertSessionHasNoErrors();
        $banner->refresh();
        $this->assertSame('imagen', $banner->tipo_alterno);
        Storage::disk('public')->assertMissing('negocios/' . $anterior);

        // Quitarlo deja el banner con un solo archivo.
        $this->actingAs($admin)->put("/admin/negocios/{$negocio->id}/banners/{$banner->id}", [
            'linkUrl' => 'www.lacolonia.cl', 'posicion' => 'lateral_izquierdo', 'quitarAlterno' => '1',
        ])->assertSessionHas('ok');
        $this->assertNull($banner->fresh()->archivo_alterno);
        auth()->logout();
        $this->get('/')->assertDontSee('class="banner-alterna"', false);
    }

    public function test_videos_se_sirven_por_partes_para_iphone(): void
    {
        $contenido = "\x00\x00\x00\x18ftypmp42" . str_repeat('A', 1000);

        // Desde el disco: responde 206 con el trozo pedido.
        Storage::disk('public')->put('negocios/clip.mp4', $contenido);
        $this->get('/media/negocios/clip.mp4', ['Range' => 'bytes=0-1'])
            ->assertStatus(206)
            ->assertHeader('Content-Range', 'bytes 0-1/' . strlen($contenido))
            ->assertHeader('Accept-Ranges', 'bytes');

        // Desde el respaldo en la base de datos (el disco se borró en un deploy).
        ArchivoGuardado::create(['ruta' => 'negocios/respaldo.mp4', 'mime' => 'video/mp4', 'contenido' => $contenido]);
        $parcial = $this->get('/media/negocios/respaldo.mp4', ['Range' => 'bytes=4-11'])
            ->assertStatus(206)
            ->assertHeader('Content-Range', 'bytes 4-11/' . strlen($contenido))
            ->assertHeader('Content-Length', '8');
        $this->assertSame('ftypmp42', $parcial->getContent());
        $this->get('/media/negocios/respaldo.mp4', ['Range' => 'bytes=-10'])->assertStatus(206)
            ->assertHeader('Content-Range', 'bytes ' . (strlen($contenido) - 10) . '-' . (strlen($contenido) - 1) . '/' . strlen($contenido));
        $this->get('/media/negocios/respaldo.mp4', ['Range' => 'bytes=99999-'])->assertStatus(416);
        $completo = $this->get('/media/negocios/respaldo.mp4')->assertOk()->assertHeader('Accept-Ranges', 'bytes');
        $this->assertSame($contenido, $completo->getContent());
    }

    public function test_version_celular_de_avisos_laterales(): void
    {
        $admin = User::where('usuario', 'cesar')->firstOrFail();
        $negocio = \App\Models\Anunciante::create(['nombre_negocio' => 'La Colonia', 'rubro' => 'taller', 'descripcion' => '', 'estado' => 'activo', 'publicado_en' => now()]);

        // Aviso lateral con versión celular 300 × 250.
        $this->actingAs($admin)->post("/admin/negocios/{$negocio->id}/banners", [
            'tipoMedio' => 'imagen', 'posicion' => 'lateral_izquierdo', 'linkUrl' => 'www.lacolonia.cl',
            'archivo' => UploadedFile::fake()->image('vertical.png', 320, 1200),
            'movil' => UploadedFile::fake()->image('rectangulo.png', 600, 500),
        ])->assertSessionHas('ok');
        $conMovil = $negocio->banners()->firstOrFail();
        $this->assertSame('imagen', $conMovil->tipo_movil);
        Storage::disk('public')->assertExists('negocios/' . $conMovil->archivo_movil);

        // Aviso lateral sin versión celular: va el vertical sobre fondo difuminado.
        $sinMovil = $negocio->banners()->create(['tipo_medio' => 'imagen', 'archivo' => 'vert2.png', 'link_url' => 'https://ejemplo.cl', 'posicion' => 'lateral_derecho']);

        $html = $this->get('/')->assertOk()->getContent();
        $inicioMovil = strpos($html, 'class="laterales-movil"');
        $movil = substr($html, $inicioMovil, strpos($html, '</main>', $inicioMovil) - $inicioMovil);
        $this->assertStringContainsString('slider-pub-movil', $movil);
        $this->assertStringContainsString($conMovil->urlMovil(), $movil);
        // El aviso sin versión celular no aparece en el slider del teléfono.
        $this->assertStringNotContainsString(route('publicidad.clic', $sinMovil), $movil);
        $this->assertSame(1, substr_count($movil, 'class="slider-pub-slide"'));
        // En el costado (pantallas grandes) se sigue usando el vertical.
        $this->assertStringNotContainsString($conMovil->urlMovil(), substr($html, 0, strpos($html, 'class="laterales-movil"')));

        // El admin ve el campo y puede quitar la versión celular.
        $this->actingAs($admin)->get("/admin/negocios/{$negocio->id}")->assertSee('Versión celular (300 × 250)');
        $archivo = $conMovil->archivo_movil;
        $this->actingAs($admin)->put("/admin/negocios/{$negocio->id}/banners/{$conMovil->id}", [
            'linkUrl' => 'www.lacolonia.cl', 'posicion' => 'lateral_izquierdo', 'quitarMovil' => '1',
        ])->assertSessionHas('ok');
        $this->assertNull($conMovil->fresh()->archivo_movil);
        Storage::disk('public')->assertMissing('negocios/' . $archivo);
    }

    public function test_slider_del_banner_principal(): void
    {
        $admin = User::where('usuario', 'cesar')->firstOrFail();

        // Sin banners extra: solo el diseño de AutoRuta, sin slider.
        $this->get('/')->assertSee('img/banner-portada.jpg', false)->assertDontSee('slider-portada', false)
            ->assertSee('class="hero"', false)->assertSee('Tu próximo auto');

        // Banner con link y versión celular.
        $this->actingAs($admin)->post('/admin/portada', [
            'archivo' => UploadedFile::fake()->image('oferta.jpg', 2087, 753),
            'movil' => UploadedFile::fake()->image('oferta-movil.jpg', 1080, 390),
            'linkUrl' => 'www.ofertas.cl',
        ])->assertSessionHas('ok');
        $medio = \App\Models\PortadaMedio::firstOrFail();
        $this->assertSame('https://www.ofertas.cl', $medio->link_url);
        Storage::disk('public')->assertExists('portada/' . $medio->archivo_movil);

        // Video de ~2,5 MB subido en trozos (como lo hace el navegador), sin link.
        $video = "\x00\x00\x00\x18ftypmp42\x00\x00\x00\x00mp42isom" . str_repeat("\x00", 2_500_000);
        $subida = (string) \Illuminate\Support\Str::uuid();
        foreach (str_split($video, 1024 * 1024) as $i => $parte) {
            $this->actingAs($admin)->post('/admin/banners/trozo', ['subida' => $subida, 'indice' => $i, 'trozo' => UploadedFile::fake()->createWithContent('trozo', $parte)])->assertOk();
        }
        $this->actingAs($admin)->post('/admin/portada', ['archivo_subida' => $subida, 'archivo_total' => 3, 'archivo_nombre' => 'promo.mp4'])
            ->assertSessionHasNoErrors()->assertSessionHas('ok');
        $this->assertSame('video', \App\Models\PortadaMedio::latest('id')->first()->tipo_medio);

        // En el inicio: slider con el banner de AutoRuta primero y los 2 banners después (3 puntos).
        auth()->logout();
        $html = $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('slider-portada', $html);
        $this->assertLessThan(strpos($html, $medio->url()), strpos($html, 'img/banner-portada.jpg'));
        $this->assertStringContainsString('href="https://www.ofertas.cl/?utm_source=autoruta&amp;utm_medium=banner&amp;utm_campaign=publicidad"', $html);
        $this->assertStringContainsString($medio->urlMovil(), $html);
        $this->assertSame(3, substr_count($html, 'aria-label="Ir al banner'));

        // Máximo 3 banners extra.
        $this->actingAs($admin)->post('/admin/portada', ['archivo' => UploadedFile::fake()->image('c.jpg', 2087, 753)])->assertSessionHas('ok');
        $this->actingAs($admin)->post('/admin/portada', ['archivo' => UploadedFile::fake()->image('d.jpg', 2087, 753)])->assertSessionHas('error');
        $this->assertSame(3, \App\Models\PortadaMedio::count());

        // Editar el link y quitar la versión celular; eliminar borra los archivos.
        $movil = $medio->archivo_movil;
        $this->actingAs($admin)->put("/admin/portada/{$medio->id}", ['linkUrl' => '', 'quitarMovil' => '1'])->assertSessionHas('ok');
        $medio->refresh();
        $this->assertNull($medio->link_url);
        $this->assertNull($medio->archivo_movil);
        Storage::disk('public')->assertMissing('portada/' . $movil);
        $this->actingAs($admin)->put("/admin/portada/{$medio->id}", ['linkUrl' => 'javascript:alert(1)'])->assertSessionHasErrors('linkUrl');
        $this->actingAs($admin)->delete("/admin/portada/{$medio->id}")->assertSessionHas('ok');
        Storage::disk('public')->assertMissing('portada/' . $medio->archivo);
        $this->actingAs($admin)->get('/admin/portada')->assertOk()->assertSee('Banner de AutoRuta (fijo)');
    }

    public function test_banner_lateral_5_se_muestra_en_costado_y_en_celular(): void
    {
        $negocio = \App\Models\Anunciante::create(['nombre_negocio' => 'Lateral 5', 'rubro' => 'taller', 'descripcion' => '', 'estado' => 'activo', 'publicado_en' => now()]);
        $banner = $negocio->banners()->create(['tipo_medio' => 'imagen', 'archivo' => 'lat5.jpg', 'link_url' => 'https://ejemplo.cl', 'posicion' => 'lateral_izquierdo_5']);

        $html = $this->get('/')->assertOk()->getContent();

        // Solo en el costado (pantallas grandes): sin versión celular no va en el slider del teléfono.
        $this->assertSame(1, substr_count($html, route('publicidad.clic', $banner)));
        $this->assertSame(1, substr_count($html, 'class="laterales-movil"'));
        $this->assertSame(10, substr_count($html, 'class="banner-lateral-tramo"'));
    }

    public function test_vendedor_sin_automotora_sale_como_particular(): void
    {
        $particular = $this->aviso($this->vendedor());
        $automotora = $this->aviso($this->vendedor(['nombre_comercial' => 'Automotora Sur']), ['marca' => 'Mazda']);

        $this->get('/vehiculos/' . $particular->id)->assertOk()->assertSee('vendedor-particular', false);
        $this->get('/vehiculos/' . $automotora->id)->assertOk()->assertSee('Automotora Sur')->assertDontSee('vendedor-particular', false);
        $this->assertSame(1, substr_count($this->get('/vehiculos')->assertOk()->getContent(), 'meta-particular'));
    }

    public function test_bloque_de_comunas_queda_oculto_en_toda_la_web(): void
    {
        $this->aviso($this->vendedor());

        foreach (['/', '/vehiculos', '/vender-mi-auto', '/autos-usados/osorno', '/autos-usados/region-de-los-lagos'] as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            $this->assertSame(substr_count($html, 'class="comunas-seo"'), substr_count($html, 'class="comunas-seo" hidden'), "Bloque de comunas visible en {$url}");
        }
    }
}
