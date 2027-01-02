<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Correo;
use App\Support\GymPerfil;
use App\Support\Perfil;
use App\Support\Push;
use App\Support\Tutoriales;
use App\Support\Zona;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Tu perfil: nombre, @usuario, foto, portada, correo, contraseña, sesiones y ajustes. */
class PerfilController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $rutinas = $user->rutinasActivas()->whereNotNull('hora')->orderBy('hora')->get()
            ->filter(fn ($r) => $r->days)
            ->map(fn ($r) => ['nombre' => $r->name, 'dias' => $r->diasTexto(), 'hora' => $r->horaTexto()])->values();

        return view('app.perfil', [
            'actual' => 'perfil',
            'datosPerfil' => $this->datos($request),
            'rutinasConHora' => $rutinas,
        ]);
    }

    public function datos(Request $request): array
    {
        $user = $request->user();
        $edad = GymPerfil::edad($user);

        return Perfil::tarjeta($user) + [
            'correo' => $user->email,
            'confirmarCorreo' => Correo::listo() && $user->email_verified_at === null,
            'fotoPropia' => (bool) $user->photo && $user->photo !== 'ninguna',
            'fotoGoogle' => $user->avatar,
            'tieneContrasena' => $user->password !== null,
            'google' => $user->google_id !== null,
            'sesiones' => Perfil::sesiones($user, $request->session()->getId(), $request),
            'sugerencias' => $user->username ? [] : Perfil::sugerencias($user),
            'cuerpo' => GymPerfil::completo($user) ? [
                'edad' => $edad, 'altura' => $user->gym_height, 'peso' => GymPerfil::peso($user),
                'sexo' => GymPerfil::SEXOS[$user->gym_sex] ?? null, 'objetivo' => GymPerfil::OBJETIVOS[$user->gym_objective][0] ?? null,
                'nivel' => GymPerfil::NIVELES[$user->gym_level][0] ?? null, 'dias' => $user->gym_goal,
            ] : null,
            'agua' => (bool) $user->aviso_agua,
            'moneda' => $user->money_currency ?: 'COP',
            'zona' => $user->timezone, // null = automática
        ];
    }

    // ---------- Lo básico ----------

    public function update(Request $request): JsonResponse
    {
        $user = $request->user();
        if ($request->has('usuario')) {
            $request->merge(['usuario' => Perfil::limpiarUsuario($request->input('usuario')) ?: null]);
        }
        $v = $request->validate([
            'nombre' => ['sometimes', 'required', 'string', 'max:60'],
            'usuario' => ['sometimes', 'nullable', 'string', 'max:20'],
            'pronombres' => ['sometimes', 'nullable', 'string', 'max:30'],
            'bio' => ['sometimes', 'nullable', 'string', 'max:190'],
            'estado_emoji' => ['sometimes', 'nullable', 'string', 'max:16'],
            'estado_texto' => ['sometimes', 'nullable', 'string', 'max:80'],
            'portada' => ['sometimes', 'string', function ($campo, $valor, $falla) use ($user) {
                if (! is_string($valor) || ! (Perfil::esPortada($valor) || ($valor === 'propia' && $user->banner))) {
                    $falla('Esa portada no existe.');
                }
            }],
            'tema' => ['sometimes', 'nullable', 'array', 'size:3'],
            'tema.*' => ['integer', 'min:0', 'max:360'],
            'efecto' => ['sometimes', Rule::in(array_keys(Perfil::EFECTOS))],
            'fuente' => ['sometimes', Rule::in(array_keys(Perfil::FUENTES))],
            'estilo_nombre' => ['sometimes', Rule::in(array_keys(Perfil::NOMBRES))],
        ], [
            'nombre.required' => 'Escribe tu nombre.', 'nombre.max' => 'Máximo 60 caracteres.', 'bio.max' => '"Sobre mí" puede tener máximo 190 caracteres.',
            'pronombres.max' => 'Los pronombres pueden tener máximo 30 caracteres.', 'estado_texto.max' => 'El estado puede tener máximo 80 caracteres.',
            'estado_emoji.max' => 'Elige un solo emoji.', 'portada.in' => 'Esa portada no existe.',
        ]);

        if (array_key_exists('usuario', $v) && $v['usuario'] !== null && ($p = Perfil::problemaUsuario($v['usuario'], $user))) {
            return response()->json(['message' => $p, 'errors' => ['usuario' => [$p]]], 422);
        }
        $texto = fn ($x) => ($x = trim(preg_replace('/\s+/u', ' ', (string) $x))) === '' ? null : $x;
        $mapa = ['nombre' => 'name', 'usuario' => 'username', 'pronombres' => 'pronouns', 'bio' => 'bio', 'estado_emoji' => 'status_emoji', 'estado_texto' => 'status_text', 'portada' => 'cover'];
        $cambios = [];
        foreach ($mapa as $campo => $columna) {
            if (array_key_exists($campo, $v)) {
                $cambios[$columna] = $campo === 'bio' ? (trim((string) $v['bio']) ?: null) : $texto($v[$campo]);
            }
        }
        if (isset($cambios['cover'])) {
            $cambios['cover'] = strtolower($cambios['cover']);
        }
        $estilo = Perfil::estilo($user);
        foreach (['tema' => 'tema', 'efecto' => 'efecto', 'fuente' => 'fuente', 'estilo_nombre' => 'nombre'] as $campo => $llave) {
            if (array_key_exists($campo, $v)) {
                $estilo[$llave] = $v[$campo];
            }
        }
        $user->profile_style = $estilo;
        $user->forceFill($cambios + ['profile_style' => Perfil::estilo($user)])->save(); // normalizado

        return response()->json($this->datos($request));
    }

    public function usuarioLibre(Request $request): JsonResponse
    {
        $u = Perfil::limpiarUsuario($request->query('u'));
        $p = $u === '' ? 'Escribe un nombre de usuario.' : Perfil::problemaUsuario($u, $request->user());

        return response()->json(['usuario' => $u, 'libre' => $p === null, 'motivo' => $p]);
    }

    // ---------- Foto ----------

    public function subirFoto(Request $request): JsonResponse
    {
        $user = $request->user();
        $request->validate([
            'foto' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp,gif', 'max:4096', 'dimensions:min_width=64,min_height=64,max_width=4096,max_height=4096'],
        ], [
            'foto.required' => 'Elige una foto.', 'foto.image' => 'El archivo no es una imagen.', 'foto.mimes' => 'La foto debe ser JPG, PNG, WEBP o GIF.',
            'foto.max' => 'La foto pesa mucho (máximo 4 MB).', 'foto.dimensions' => 'La foto es muy pequeña o muy grande.',
        ]);
        $this->borrarFoto($user);
        $nombre = Str::uuid()->toString().'.'.strtolower($request->file('foto')->extension() ?: 'jpg');
        $request->file('foto')->storeAs(Perfil::carpeta($user->id), $nombre);
        $user->forceFill(['photo' => $nombre])->save();

        return response()->json($this->datos($request));
    }

    /** modo: "google" vuelve a la foto de Google (o la inicial si no hay); "ninguna" = solo la inicial. */
    public function quitarFoto(Request $request): JsonResponse
    {
        $user = $request->user();
        $modo = $request->input('modo') === 'ninguna' ? 'ninguna' : null;
        $this->borrarFoto($user);
        $user->forceFill(['photo' => $modo])->save();

        return response()->json($this->datos($request));
    }

    public function foto(Request $request): BinaryFileResponse
    {
        $user = $request->user();
        abort_unless($user->photo && $user->photo !== 'ninguna', 404);
        $ruta = Perfil::carpeta($user->id).'/'.$user->photo;
        abort_unless(Storage::exists($ruta), 404);

        return response()->file(Storage::path($ruta), ['Cache-Control' => 'private, max-age=604800, immutable']);
    }

    public function subirPortada(Request $request): JsonResponse
    {
        $user = $request->user();
        $request->validate([
            'portada' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp,gif', 'max:6144', 'dimensions:min_width=300,min_height=100,max_width=6000,max_height=6000'],
        ], [
            'portada.required' => 'Elige una imagen.', 'portada.image' => 'El archivo no es una imagen.', 'portada.mimes' => 'La portada debe ser JPG, PNG, WEBP o GIF.',
            'portada.max' => 'La imagen pesa mucho (máximo 6 MB).', 'portada.dimensions' => 'La imagen es muy pequeña (mínimo 300 × 100).',
        ]);
        $this->borrarBanner($user);
        $nombre = 'portada-'.Str::uuid()->toString().'.'.strtolower($request->file('portada')->extension() ?: 'jpg');
        $request->file('portada')->storeAs(Perfil::carpeta($user->id), $nombre);
        $user->forceFill(['banner' => $nombre, 'cover' => 'propia'])->save();

        return response()->json($this->datos($request));
    }

    public function quitarPortada(Request $request): JsonResponse
    {
        $user = $request->user();
        $this->borrarBanner($user);
        $user->forceFill(['banner' => null, 'cover' => $user->cover === 'propia' ? 'noche' : $user->cover])->save();

        return response()->json($this->datos($request));
    }

    public function portada(Request $request): BinaryFileResponse
    {
        $user = $request->user();
        abort_unless($user->banner, 404);
        $ruta = Perfil::carpeta($user->id).'/'.$user->banner;
        abort_unless(Storage::exists($ruta), 404);

        return response()->file(Storage::path($ruta), ['Cache-Control' => 'private, max-age=604800, immutable']);
    }

    private function borrarBanner(User $user): void
    {
        if ($user->banner) {
            Storage::delete(Perfil::carpeta($user->id).'/'.$user->banner);
        }
    }

    private function borrarFoto(User $user): void
    {
        if ($user->photo && $user->photo !== 'ninguna') {
            Storage::delete(Perfil::carpeta($user->id).'/'.$user->photo);
        }
    }

    // ---------- Correo y contraseña ----------

    public function correo(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->password !== null, 422, 'Primero crea una contraseña para poder cambiar el correo.');
        $request->merge(['correo' => Str::lower(trim((string) $request->input('correo')))]);
        $v = $request->validate([
            'correo' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'contrasena' => ['required', 'string'],
        ], [
            'correo.required' => 'Escribe el correo nuevo.', 'correo.email' => 'Ese correo no parece válido.',
            'correo.unique' => 'Ya hay una cuenta con ese correo.', 'contrasena.required' => 'Escribe tu contraseña para confirmar.',
        ]);
        $this->comprobar($user, $v['contrasena']);
        if ($v['correo'] !== $user->email) {
            // El correo nuevo no está comprobado: si alguien entra con Google usando ese correo, manda Google
            $user->forceFill(['email' => $v['correo'], 'email_verified_at' => null])->save();
            if (Correo::listo() && ! Correo::demasiados(Correo::CONFIRMAR, $user->email)) {
                Correo::enviarLuego($user, Correo::CONFIRMAR);
            }
        }

        return response()->json($this->datos($request));
    }

    public function contrasena(Request $request): JsonResponse
    {
        $user = $request->user();
        $tenia = $user->password !== null;
        $v = $request->validate([
            'actual' => [$tenia ? 'required' : 'nullable', 'string'],
            'nueva' => ['required', 'confirmed', Password::min(8)],
        ], [
            'actual.required' => 'Escribe tu contraseña actual.',
            'nueva.required' => 'Escribe la contraseña nueva.', 'nueva.confirmed' => 'Las contraseñas nuevas no coinciden.',
            'nueva.min' => 'La contraseña debe tener al menos 8 caracteres.',
        ]);
        if ($tenia) {
            $this->comprobar($user, $v['actual']);
        }
        $user->forceFill(['password' => $v['nueva']])->setRememberToken(Str::random(60));
        $user->save();
        // Los demás dispositivos tienen que volver a entrar; este sigue con la sesión iniciada
        $cerradas = Perfil::cerrarSesiones($user, $request->session()->getId());
        Auth::login($user, remember: true);
        $request->session()->regenerate();

        return response()->json(['cerradas' => $cerradas] + $this->datos($request));
    }

    // ---------- Sesiones ----------

    public function cerrarSesion(Request $request, string $llave): JsonResponse
    {
        $user = $request->user();
        $n = Perfil::cerrarSesiones($user, $request->session()->getId(), $llave);
        abort_if($n === 0, 404, 'Esa sesión ya no existe.');
        $this->renovarRecuerdame($request, $user);

        return response()->json(['sesiones' => Perfil::sesiones($user, $request->session()->getId(), $request)]);
    }

    public function cerrarOtras(Request $request): JsonResponse
    {
        $user = $request->user();
        $n = Perfil::cerrarSesiones($user, $request->session()->getId());
        $this->renovarRecuerdame($request, $user);

        return response()->json(['cerradas' => $n, 'sesiones' => Perfil::sesiones($user, $request->session()->getId(), $request)]);
    }

    /** Para que un dispositivo cerrado no vuelva a entrar solo con "mantener la sesión". */
    private function renovarRecuerdame(Request $request, User $user): void
    {
        $user->setRememberToken(Str::random(60));
        $user->save();
        Auth::login($user, remember: true);
        $request->session()->regenerate();
    }

    // ---------- Zona horaria ----------

    /** zona: una de la lista, o null para usar la del dispositivo. */
    public function zona(Request $request): JsonResponse
    {
        $v = $request->validate([
            'zona' => ['present', 'nullable', 'string', fn ($campo, $valor, $falla) => Zona::existe($valor) || $falla('Esa zona horaria no existe.')],
        ]);
        Zona::cambiar($request->user(), $v['zona']);

        return response()->json(['zona' => $v['zona'], 'actual' => Zona::actual()]);
    }

    /** Vio (o saltó) el tutorial de Nox de un módulo: no vuelve a salir solo. */
    public function tutorialVisto(Request $request, string $modulo): JsonResponse
    {
        Tutoriales::marcar($request->user(), $modulo);

        return response()->json(['ok' => true]);
    }

    // ---------- Tus datos ----------

    public function exportar(Request $request)
    {
        $user = $request->user();
        $nombre = 'midnight-rise-'.($user->username ?: 'mis-datos').'-'.now()->format('Y-m-d').'.json';

        return response()->streamDownload(function () use ($user) {
            echo json_encode(Perfil::exportar($user), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }, $nombre, ['Content-Type' => 'application/json; charset=utf-8']);
    }

    public function borrar(Request $request): JsonResponse
    {
        $user = $request->user();
        $v = $request->validate([
            'confirmar' => ['required', 'in:BORRAR'],
            'contrasena' => [$user->password !== null ? 'required' : 'nullable', 'string'],
        ], ['confirmar.*' => 'Escribe BORRAR para confirmar.', 'contrasena.required' => 'Escribe tu contraseña para confirmar.']);
        if ($user->password !== null) {
            $this->comprobar($user, $v['contrasena']);
        }
        foreach ($user->pushSubscriptions as $s) {
            $s->delete();
        }
        Auth::logout();
        Perfil::borrarCuenta($user);
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(['ir' => '/']);
    }

    private function comprobar(User $user, ?string $clave): void
    {
        if (! Hash::check((string) $clave, (string) $user->password)) {
            abort(response()->json(['message' => 'La contraseña no es correcta.', 'errors' => ['contrasena' => ['La contraseña no es correcta.'], 'actual' => ['La contraseña no es correcta.']]], 422));
        }
    }
}
