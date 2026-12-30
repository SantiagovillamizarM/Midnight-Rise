<?php

namespace App\Http\Controllers;

use App\Models\Debt;
use App\Models\MoneyAccount;
use App\Models\MoneyCategory;
use App\Models\MoneyTransaction;
use App\Models\RecurringPayment;
use App\Models\SavingsGoal;
use App\Models\User;
use App\Support\Dinero;
use App\Support\Zona;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Dinero: cuentas, gastos e ingresos por categoría, presupuestos, pagos fijos,
 * metas de ahorro y deudas.
 */
class DineroController extends Controller
{
    public function index(): View
    {
        return view('app.dinero', ['actual' => 'dinero']);
    }

    /** Todo lo de un mes (por defecto el actual). */
    public function datos(Request $request): JsonResponse
    {
        $user = $request->user();
        Dinero::preparar($user);
        $hoy = Zona::ahora()->toDateString();
        $mes = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) $request->query('mes')) ? $request->query('mes') : substr($hoy, 0, 7);

        return response()->json([
            'hoy' => $hoy,
            'moneda' => $user->money_currency ?: 'COP',
            'cuentas' => Dinero::saldos($user),
            'categorias' => $user->moneyCategories()->orderBy('position')->orderBy('id')->get()->map->json(),
            'mes' => Dinero::mes($user, $mes, $hoy),
            'meses' => Dinero::meses($user, $mes),
            'fijos' => $user->recurringPayments()->orderBy('next_date')->get()->map->json(),
            'metas' => Dinero::metas($user, $hoy),
            'deudas' => Dinero::deudas($user),
            'siguiendo' => $user->money_tips ?? [],
        ]);
    }

    // ---------- Movimientos ----------

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        $t = $user->moneyTransactions()->create($this->movimiento($request, $user));

        return response()->json(['movimiento' => $t->json(), 'alerta' => $this->alertaPresupuesto($user, $t)], 201);
    }

    public function update(Request $request, MoneyTransaction $movimiento): JsonResponse
    {
        $user = $request->user();
        abort_unless($movimiento->user_id === $user->id, 404);
        abort_unless(in_array($movimiento->type, ['gasto', 'ingreso', 'transferencia'], true), 422, 'Este movimiento se edita desde su meta o deuda.');
        $movimiento->update($this->movimiento($request, $user));

        return response()->json(['movimiento' => $movimiento->json(), 'alerta' => $this->alertaPresupuesto($user, $movimiento)]);
    }

    public function destroy(Request $request, MoneyTransaction $movimiento): JsonResponse
    {
        abort_unless($movimiento->user_id === $request->user()->id, 404);
        $movimiento->delete();

        return response()->json(['ok' => true]);
    }

    /** Valida un gasto, ingreso o transferencia. */
    private function movimiento(Request $request, User $user): array
    {
        $this->montoNormal($request);
        $v = $request->validate([
            'tipo' => ['required', Rule::in(['gasto', 'ingreso', 'transferencia'])],
            'monto' => ['required', 'numeric', 'min:0.01', 'max:9999999999'],
            'cuenta' => ['required', $this->dueno($user, 'money_accounts')],
            'destino' => ['nullable', 'required_if:tipo,transferencia', 'different:cuenta', $this->dueno($user, 'money_accounts')],
            'categoria' => ['nullable', $this->dueno($user, 'money_categories')],
            'fecha' => ['required', 'date_format:Y-m-d'],
            'nota' => ['nullable', 'string', 'max:120'],
        ], [
            'monto.required' => 'Escribe el monto.', 'monto.min' => 'Escribe el monto.', 'monto.*' => 'Revisa el monto.',
            'cuenta.*' => 'Elige una cuenta.', 'destino.required_if' => 'Elige a qué cuenta pasa.', 'destino.different' => 'Elige otra cuenta de destino.',
        ]);
        $transfer = $v['tipo'] === 'transferencia';
        if (! $transfer && ! empty($v['categoria'])) {
            $kind = $user->moneyCategories()->whereKey($v['categoria'])->value('kind');
            abort_if($kind !== $v['tipo'], 422, 'Esa categoría no es de '.($v['tipo'] === 'gasto' ? 'gastos.' : 'ingresos.'));
        }

        return [
            'type' => $v['tipo'], 'amount' => round((float) $v['monto'], 2), 'sign' => $v['tipo'] === 'ingreso' ? 1 : -1,
            'account_id' => $v['cuenta'], 'to_account_id' => $transfer ? $v['destino'] : null,
            'category_id' => $transfer ? null : ($v['categoria'] ?? null),
            'date' => $v['fecha'], 'note' => isset($v['nota']) && trim($v['nota']) !== '' ? trim($v['nota']) : null,
        ];
    }

    /** Si el gasto acercó o pasó el presupuesto de su categoría este mes. */
    private function alertaPresupuesto(User $user, MoneyTransaction $t): ?array
    {
        if ($t->type !== 'gasto' || ! $t->category_id) {
            return null;
        }
        $c = $user->moneyCategories()->find($t->category_id);
        if (! $c?->budget) {
            return null;
        }
        $ini = $t->date->copy()->startOfMonth()->toDateString();
        $fin = $t->date->copy()->endOfMonth()->toDateString();
        $total = (float) $user->moneyTransactions()->where('type', 'gasto')->where('category_id', $c->id)->whereBetween('date', [$ini, $fin])->sum('amount');
        $antes = $total - $t->amount;
        $nivel = match (true) {
            $total > $c->budget && $antes <= $c->budget => 'pasado',
            $total >= $c->budget * 0.8 && $antes < $c->budget * 0.8 => 'cerca',
            default => null,
        };

        return $nivel ? ['nivel' => $nivel, 'categoria' => $c->name, 'gastado' => round($total, 2), 'presupuesto' => $c->budget] : null;
    }

    // ---------- Cuentas ----------

    public function crearCuenta(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_if($user->moneyAccounts()->count() >= MoneyAccount::MAXIMO, 422, 'Llegaste al máximo de cuentas.');
        $a = $user->moneyAccounts()->create($this->cuenta($request) + ['position' => $user->moneyAccounts()->max('position') + 1]);

        return response()->json(['id' => $a->id], 201);
    }

    public function editarCuenta(Request $request, MoneyAccount $cuenta): JsonResponse
    {
        abort_unless($cuenta->user_id === $request->user()->id, 404);
        $cuenta->update($this->cuenta($request) + ['archived' => $request->boolean('archivada')]);

        return response()->json(['ok' => true]);
    }

    public function borrarCuenta(Request $request, MoneyAccount $cuenta): JsonResponse
    {
        $user = $request->user();
        abort_unless($cuenta->user_id === $user->id, 404);
        abort_if($user->moneyAccounts()->count() <= 1, 422, 'Necesitas al menos una cuenta.');
        $usada = $user->moneyTransactions()->where(fn ($q) => $q->where('account_id', $cuenta->id)->orWhere('to_account_id', $cuenta->id))->exists();
        abort_if($usada && ! $request->boolean('confirmar'), 422, 'Esta cuenta tiene movimientos: archívala o confirma que quieres borrarla con todo.');
        $cuenta->delete();

        return response()->json(['ok' => true]);
    }

    private function cuenta(Request $request): array
    {
        $this->montoNormal($request, 'inicial');
        $v = $request->validate([
            'nombre' => ['required', 'string', 'max:40'],
            'tipo' => ['required', Rule::in(array_keys(MoneyAccount::TIPOS))],
            'color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'inicial' => ['nullable', 'numeric', 'min:-9999999999', 'max:9999999999'],
        ], ['nombre.required' => 'Ponle un nombre a la cuenta.']);

        return ['name' => trim($v['nombre']), 'kind' => $v['tipo'], 'color' => $v['color'], 'initial_balance' => round((float) ($v['inicial'] ?? 0), 2)];
    }

    // ---------- Categorías y presupuestos ----------

    public function crearCategoria(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_if($user->moneyCategories()->count() >= MoneyCategory::MAXIMO, 422, 'Llegaste al máximo de categorías.');
        $c = $user->moneyCategories()->create($this->categoria($request) + ['position' => $user->moneyCategories()->max('position') + 1]);

        return response()->json($c->json(), 201);
    }

    public function editarCategoria(Request $request, MoneyCategory $categoria): JsonResponse
    {
        abort_unless($categoria->user_id === $request->user()->id, 404);
        $datos = $this->categoria($request);
        unset($datos['kind']); // el tipo no cambia (sus movimientos dejarían de cuadrar)
        $categoria->update($datos);

        return response()->json($categoria->json());
    }

    public function borrarCategoria(Request $request, MoneyCategory $categoria): JsonResponse
    {
        abort_unless($categoria->user_id === $request->user()->id, 404);
        $categoria->delete(); // sus movimientos quedan "sin categoría"

        return response()->json(['ok' => true]);
    }

    private function categoria(Request $request): array
    {
        $this->montoNormal($request, 'presupuesto');
        $v = $request->validate([
            'nombre' => ['required', 'string', 'max:30'],
            'tipo' => ['required', Rule::in(['gasto', 'ingreso'])],
            'icono' => ['required', Rule::in(Dinero::ICONOS)],
            'color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'presupuesto' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
        ], ['nombre.required' => 'Ponle un nombre a la categoría.']);

        return [
            'name' => trim($v['nombre']), 'kind' => $v['tipo'], 'icon' => $v['icono'], 'color' => $v['color'],
            'budget' => $v['tipo'] === 'gasto' && ! empty($v['presupuesto']) ? round((float) $v['presupuesto'], 2) : null,
        ];
    }

    // ---------- Pagos fijos ----------

    public function crearFijo(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_if($user->recurringPayments()->count() >= RecurringPayment::MAXIMO, 422, 'Llegaste al máximo de pagos fijos.');
        $f = $user->recurringPayments()->create($this->fijo($request, $user));

        return response()->json($f->json(), 201);
    }

    public function editarFijo(Request $request, RecurringPayment $fijo): JsonResponse
    {
        abort_unless($fijo->user_id === $request->user()->id, 404);
        $fijo->fill($this->fijo($request, $request->user()));
        if ($fijo->isDirty(['next_date', 'remind_days'])) {
            $fijo->notified_for = null;
        }
        $fijo->save();

        return response()->json($fijo->json());
    }

    public function borrarFijo(Request $request, RecurringPayment $fijo): JsonResponse
    {
        abort_unless($fijo->user_id === $request->user()->id, 404);
        $fijo->delete();

        return response()->json(['ok' => true]);
    }

    /** "Ya lo pagué": anota el movimiento (con el monto de este mes) y pasa a la fecha siguiente. */
    public function pagarFijo(Request $request, RecurringPayment $fijo): JsonResponse
    {
        $user = $request->user();
        abort_unless($fijo->user_id === $user->id, 404);
        $this->montoNormal($request);
        $v = $request->validate([
            'monto' => ['nullable', 'numeric', 'min:0.01', 'max:9999999999'],
            'cuenta' => ['nullable', $this->dueno($user, 'money_accounts')],
            'fecha' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $t = self::registrarFijo($fijo, $v['fecha'] ?? Zona::ahora()->toDateString(), isset($v['monto']) ? (float) $v['monto'] : null, $v['cuenta'] ?? null);

        return response()->json(['movimiento' => $t->json(), 'fijo' => $fijo->fresh()->json(), 'alerta' => $this->alertaPresupuesto($user, $t)], 201);
    }

    /** Anota un pago fijo y avanza su fecha (lo usa también el aviso automático). */
    public static function registrarFijo(RecurringPayment $f, string $fecha, ?float $monto = null, ?int $cuenta = null): MoneyTransaction
    {
        $cuenta ??= $f->account_id ?? $f->user->moneyAccounts()->where('archived', false)->orderBy('position')->value('id');
        $t = $f->user->moneyTransactions()->create([
            'type' => $f->type, 'amount' => round($monto ?? $f->amount, 2), 'sign' => $f->type === 'ingreso' ? 1 : -1,
            'account_id' => $cuenta, 'category_id' => $f->category_id, 'recurring_id' => $f->id, 'date' => $fecha, 'note' => $f->name,
        ]);
        $f->forceFill(['next_date' => $f->siguiente($f->next_date)->toDateString(), 'notified_for' => null])->save();

        return $t;
    }

    private function fijo(Request $request, User $user): array
    {
        $this->montoNormal($request);
        $v = $request->validate([
            'nombre' => ['required', 'string', 'max:60'],
            'tipo' => ['required', Rule::in(['gasto', 'ingreso'])],
            'monto' => ['required', 'numeric', 'min:0.01', 'max:9999999999'],
            'cuenta' => ['nullable', $this->dueno($user, 'money_accounts')],
            'categoria' => ['nullable', $this->dueno($user, 'money_categories')],
            'frecuencia' => ['required', Rule::in(array_keys(RecurringPayment::FRECUENCIAS))],
            'fecha' => ['required', 'date_format:Y-m-d'],
            'aviso' => ['nullable', 'integer', Rule::in(array_keys(RecurringPayment::AVISOS))],
            'auto' => ['boolean'],
        ], ['nombre.required' => 'Ponle un nombre (ej. Arriendo).', 'monto.*' => 'Escribe el monto.', 'fecha.*' => 'Elige la próxima fecha.']);

        return [
            'name' => trim($v['nombre']), 'type' => $v['tipo'], 'amount' => round((float) $v['monto'], 2),
            'account_id' => $v['cuenta'] ?? null, 'category_id' => $v['categoria'] ?? null, 'frequency' => $v['frecuencia'],
            'next_date' => $v['fecha'], 'remind_days' => $v['aviso'] ?? null, 'auto' => $v['auto'] ?? false, 'timezone' => Zona::actual(),
        ];
    }

    // ---------- Metas de ahorro ----------

    public function crearMeta(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_if($user->savingsGoals()->count() >= SavingsGoal::MAXIMO, 422, 'Llegaste al máximo de metas.');
        $g = $user->savingsGoals()->create($this->meta($request));

        return response()->json(['id' => $g->id], 201);
    }

    public function editarMeta(Request $request, SavingsGoal $meta): JsonResponse
    {
        abort_unless($meta->user_id === $request->user()->id, 404);
        $meta->update($this->meta($request));

        return response()->json(['ok' => true]);
    }

    /** Borra la meta; lo ahorrado vuelve a las cuentas de donde salió (se borran sus aportes). */
    public function borrarMeta(Request $request, SavingsGoal $meta): JsonResponse
    {
        abort_unless($meta->user_id === $request->user()->id, 404);
        $meta->delete();

        return response()->json(['ok' => true]);
    }

    /** Aportar (monto positivo, sale de una cuenta) o retirar (vuelve a una cuenta). */
    public function aportar(Request $request, SavingsGoal $meta): JsonResponse
    {
        $user = $request->user();
        abort_unless($meta->user_id === $user->id, 404);
        $this->montoNormal($request);
        $v = $request->validate([
            'monto' => ['required', 'numeric', 'min:0.01', 'max:9999999999'],
            'retirar' => ['boolean'],
            'cuenta' => ['required', $this->dueno($user, 'money_accounts')],
            'fecha' => ['required', 'date_format:Y-m-d'],
        ], ['monto.*' => 'Escribe el monto.', 'cuenta.*' => 'Elige una cuenta.']);
        $retirar = $v['retirar'] ?? false;
        $lleva = (float) $meta->movimientos()->sum('amount');
        abort_if($retirar && $v['monto'] > $lleva + 0.001, 422, 'No puedes retirar más de lo ahorrado.');
        $monto = round((float) $v['monto'], 2) * ($retirar ? -1 : 1);
        // amount con signo: lo ahorrado es la suma; la cuenta pierde lo que la meta gana
        $t = $user->moneyTransactions()->create(['type' => 'ahorro', 'amount' => $monto, 'sign' => -1, 'account_id' => $v['cuenta'], 'goal_id' => $meta->id, 'date' => $v['fecha'], 'note' => $meta->name]);
        $nuevo = $lleva + $monto;
        $cumplida = ! $meta->completed_at && $nuevo >= $meta->target;
        $meta->forceFill(['completed_at' => $nuevo >= $meta->target ? ($meta->completed_at ?? now()) : null])->save();

        return response()->json(['lleva' => round($nuevo, 2), 'cumplida' => $cumplida, 'movimiento' => $t->id], 201);
    }

    private function meta(Request $request): array
    {
        $this->montoNormal($request, 'meta');
        $v = $request->validate([
            'nombre' => ['required', 'string', 'max:40'],
            'meta' => ['required', 'numeric', 'min:1', 'max:9999999999'],
            'fecha' => ['nullable', 'date_format:Y-m-d'],
            'color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
        ], ['nombre.required' => 'Ponle un nombre (ej. Viaje).', 'meta.*' => 'Escribe cuánto quieres ahorrar.']);

        return ['name' => trim($v['nombre']), 'target' => round((float) $v['meta'], 2), 'deadline' => $v['fecha'] ?? null, 'color' => $v['color']];
    }

    // ---------- Deudas ----------

    public function crearDeuda(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_if($user->debts()->count() >= Debt::MAXIMO, 422, 'Llegaste al máximo de deudas.');
        $this->montoNormal($request);
        $v = $request->validate([
            'tipo' => ['required', Rule::in(['debo', 'medeben'])],
            'persona' => ['required', 'string', 'max:60'],
            'monto' => ['required', 'numeric', 'min:0.01', 'max:9999999999'],
            'fecha' => ['nullable', 'date_format:Y-m-d'],
            'nota' => ['nullable', 'string', 'max:200'],
            'cuenta' => ['nullable', $this->dueno($user, 'money_accounts')], // de dónde salió / a dónde entró la plata
        ], ['persona.required' => 'Escribe con quién es.', 'monto.*' => 'Escribe el monto.']);
        $d = $user->debts()->create([
            'kind' => $v['tipo'], 'person' => trim($v['persona']), 'amount' => round((float) $v['monto'], 2),
            'due_date' => $v['fecha'] ?? null, 'note' => isset($v['nota']) && trim($v['nota']) !== '' ? trim($v['nota']) : null,
        ]);
        if (! empty($v['cuenta'])) {
            // Me prestaron → la plata entra; presté → la plata sale
            $t = $user->moneyTransactions()->create([
                'type' => 'prestamo', 'amount' => $d->amount, 'sign' => $d->kind === 'debo' ? 1 : -1, 'account_id' => $v['cuenta'],
                'debt_id' => $d->id, 'date' => Zona::ahora()->toDateString(), 'note' => $d->person,
            ]);
        }

        return response()->json(['id' => $d->id, 'movimiento' => isset($t) ? $t->id : null], 201);
    }

    public function borrarDeuda(Request $request, Debt $deuda): JsonResponse
    {
        abort_unless($deuda->user_id === $request->user()->id, 404);
        $deuda->delete();

        return response()->json(['ok' => true]);
    }

    /** Un abono: si debo, sale de mi cuenta; si me deben, entra. Al completar, la deuda se cierra. */
    public function abonar(Request $request, Debt $deuda): JsonResponse
    {
        $user = $request->user();
        abort_unless($deuda->user_id === $user->id, 404);
        $this->montoNormal($request);
        $v = $request->validate([
            'monto' => ['required', 'numeric', 'min:0.01', 'max:9999999999'],
            'cuenta' => ['required', $this->dueno($user, 'money_accounts')],
            'fecha' => ['required', 'date_format:Y-m-d'],
        ], ['monto.*' => 'Escribe el monto.', 'cuenta.*' => 'Elige una cuenta.']);
        $pendiente = $deuda->amount - (float) $deuda->abonos()->sum('amount');
        abort_if($v['monto'] > $pendiente + 0.001, 422, 'El abono es mayor que lo pendiente ('.Dinero::formato($pendiente, $user->money_currency ?: 'COP').').');
        $t = $user->moneyTransactions()->create([
            'type' => 'abono', 'amount' => round((float) $v['monto'], 2), 'sign' => $deuda->kind === 'debo' ? -1 : 1,
            'account_id' => $v['cuenta'], 'debt_id' => $deuda->id, 'date' => $v['fecha'], 'note' => $deuda->person,
        ]);
        $queda = round($pendiente - $v['monto'], 2);
        $deuda->forceFill(['closed_at' => $queda <= 0 ? now() : null])->save();

        return response()->json(['pendiente' => max(0, $queda), 'cerrada' => $queda <= 0, 'movimiento' => $t->id], 201);
    }

    // ---------- Ajustes ----------

    public function ajustes(Request $request): JsonResponse
    {
        // La moneda o las estrategias de ahorro que sigue (dinero-ahorro.js)
        $v = $request->validate([
            'moneda' => [Rule::requiredIf(! $request->has('siguiendo')), Rule::in(array_keys(Dinero::simbolos()))],
            'siguiendo' => ['sometimes', 'array', 'max:60'],
            'siguiendo.*' => ['string', 'distinct', 'regex:/^[a-z0-9]{1,20}$/'],
        ]);
        $cambios = [];
        if (isset($v['moneda'])) {
            $cambios['money_currency'] = $v['moneda'];
        }
        if (isset($v['siguiendo'])) {
            $cambios['money_tips'] = array_values($v['siguiendo']);
        }
        $request->user()->forceFill($cambios)->save();

        return response()->json(array_intersect_key($v, ['moneda' => 1, 'siguiendo' => 1]));
    }

    // ---------- Ayudas ----------

    /** Acepta "1.250.000", "1250000" o "12,50" (los puntos son miles; la coma, decimales). */
    private function montoNormal(Request $request, string $campo = 'monto'): void
    {
        $m = $request->input($campo);
        if (is_string($m)) {
            $m = trim(str_replace([' ', '$'], '', $m));
            if (preg_match('/^-?[\d.]+(,\d{1,2})?$/', $m)) {
                $m = str_replace(['.', ','], ['', '.'], $m);
            }
            $request->merge([$campo => $m === '' ? null : $m]);
        }
    }

    private function dueno(User $user, string $tabla)
    {
        return Rule::exists($tabla, 'id')->where('user_id', $user->id);
    }
}
