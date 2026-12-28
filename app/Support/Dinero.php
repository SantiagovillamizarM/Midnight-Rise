<?php

namespace App\Support;

use App\Models\Debt;
use App\Models\MoneyAccount;
use App\Models\SavingsGoal;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * Dinero: categorías de arranque, saldos de las cuentas, el mes (ingresos, gastos, por categoría,
 * por día, proyección), los últimos meses, metas de ahorro y deudas.
 */
class Dinero
{
    /** Las monedas que se pueden elegir, por región: código => [nombre, símbolo, otros países que la usan (para el buscador)]. */
    public const MONEDAS = [
        'América' => [
            'COP' => ['Peso colombiano', '$'],
            'USD' => ['Dólar', 'US$', 'Ecuador El Salvador Puerto Rico Panamá EEUU USA'],
            'MXN' => ['Peso mexicano', '$'],
            'ARS' => ['Peso argentino', '$'],
            'CLP' => ['Peso chileno', '$'],
            'PEN' => ['Sol peruano', 'S/'],
            'BRL' => ['Real brasileño', 'R$'],
            'VES' => ['Bolívar venezolano', 'Bs.'],
            'BOB' => ['Boliviano', 'Bs'],
            'UYU' => ['Peso uruguayo', '$U'],
            'PYG' => ['Guaraní paraguayo', '₲'],
            'CRC' => ['Colón costarricense', '₡'],
            'GTQ' => ['Quetzal guatemalteco', 'Q'],
            'HNL' => ['Lempira hondureño', 'L'],
            'NIO' => ['Córdoba nicaragüense', 'C$'],
            'PAB' => ['Balboa panameño', 'B/.'],
            'DOP' => ['Peso dominicano', 'RD$'],
            'CUP' => ['Peso cubano', '$'],
            'CAD' => ['Dólar canadiense', 'CA$'],
        ],
        'Europa' => [
            'EUR' => ['Euro', '€', 'España Francia Italia Alemania Portugal Países Bajos Bélgica Irlanda Grecia Austria Finlandia'],
            'GBP' => ['Libra esterlina', '£'],
            'CHF' => ['Franco suizo', 'CHF'],
            'SEK' => ['Corona sueca', 'kr'],
            'NOK' => ['Corona noruega', 'kr'],
            'DKK' => ['Corona danesa', 'kr'],
            'PLN' => ['Esloti polaco', 'zł'],
            'CZK' => ['Corona checa', 'Kč'],
            'HUF' => ['Forinto húngaro', 'Ft'],
            'RON' => ['Leu rumano', 'lei'],
            'UAH' => ['Grivna ucraniana', '₴'],
            'RUB' => ['Rublo ruso', '₽'],
            'TRY' => ['Lira turca', '₺'],
        ],
        'Asia y Oceanía' => [
            'JPY' => ['Yen japonés', '¥'],
            'CNY' => ['Yuan chino', '¥'],
            'KRW' => ['Won surcoreano', '₩'],
            'INR' => ['Rupia india', '₹'],
            'IDR' => ['Rupia indonesia', 'Rp'],
            'PHP' => ['Peso filipino', '₱'],
            'THB' => ['Baht tailandés', '฿'],
            'VND' => ['Dong vietnamita', '₫'],
            'SGD' => ['Dólar de Singapur', 'S$'],
            'HKD' => ['Dólar de Hong Kong', 'HK$'],
            'TWD' => ['Dólar taiwanés', 'NT$'],
            'AUD' => ['Dólar australiano', 'A$'],
            'NZD' => ['Dólar neozelandés', 'NZ$'],
        ],
        'África y Medio Oriente' => [
            'AED' => ['Dírham emiratí', 'AED'],
            'SAR' => ['Riyal saudí', 'SAR'],
            'ILS' => ['Séquel israelí', '₪'],
            'EGP' => ['Libra egipcia', 'E£'],
            'MAD' => ['Dírham marroquí', 'MAD'],
            'ZAR' => ['Rand sudafricano', 'R'],
            'NGN' => ['Naira nigeriana', '₦'],
        ],
    ];

    /** Monedas que no usan centavos al mostrarse. */
    public const SIN_DECIMALES = ['COP', 'CLP', 'ARS', 'PYG', 'JPY', 'KRW', 'VND', 'IDR', 'HUF'];

    /** Código => símbolo, de todas. */
    public static function simbolos(): array
    {
        return array_map(fn ($m) => $m[1], array_merge(...array_values(self::MONEDAS)));
    }

    /** Las que trae cualquier persona la primera vez (se pueden editar o borrar). */
    public const CATEGORIAS = [
        ['Comida', 'gasto', 'cubiertos', '#ffb86b'],
        ['Mercado', 'gasto', 'carrito', '#7fe0a8'],
        ['Transporte', 'gasto', 'bus', '#6fd6ff'],
        ['Casa y servicios', 'gasto', 'casa', '#9aa6ff'],
        ['Salidas', 'gasto', 'copa', '#ff8fb1'],
        ['Compras', 'gasto', 'bolsa', '#c3a6ff'],
        ['Salud', 'gasto', 'cruz', '#ff9b8a'],
        ['Educación', 'gasto', 'libro', '#ffd76b'],
        ['Suscripciones', 'gasto', 'play', '#5cc8ff'],
        ['Regalos', 'gasto', 'regalo', '#f5a3ff'],
        ['Otros gastos', 'gasto', 'moneda', '#a0a4b8'],
        ['Salario', 'ingreso', 'maletin', '#7fe0a8'],
        ['Negocio y ventas', 'ingreso', 'grafica', '#6fd6ff'],
        ['Regalos recibidos', 'ingreso', 'regalo', '#f5a3ff'],
        ['Otros ingresos', 'ingreso', 'moneda', '#a0a4b8'],
    ];

    public const ICONOS = ['cubiertos', 'carrito', 'bus', 'casa', 'rayo', 'copa', 'bolsa', 'cruz', 'libro', 'play', 'regalo', 'moneda', 'maletin', 'grafica', 'pesa', 'gota', 'celular', 'tarjeta', 'corazon', 'patita', 'avion', 'herramienta'];

    public const COLORES = ['#9aa6ff', '#7fe0a8', '#6fd6ff', '#ffb86b', '#ff8fb1', '#c3a6ff', '#ff9b8a', '#ffd76b', '#5cc8ff', '#f5a3ff', '#a0a4b8'];

    /** La primera vez: categorías de siempre y una cuenta de efectivo. */
    public static function preparar(User $user): void
    {
        if (! $user->moneyCategories()->exists()) {
            foreach (self::CATEGORIAS as $i => [$n, $t, $ico, $c]) {
                $user->moneyCategories()->create(['name' => $n, 'kind' => $t, 'icon' => $ico, 'color' => $c, 'position' => $i]);
            }
        }
        if (! $user->moneyAccounts()->exists()) {
            $user->moneyAccounts()->create(['name' => 'Efectivo', 'kind' => 'efectivo', 'color' => '#7fe0a8']);
        }
    }

    /** Saldo de cada cuenta: saldo inicial + lo que entró − lo que salió. */
    public static function saldos(User $user): array
    {
        $mov = $user->moneyTransactions()->selectRaw('account_id, SUM(sign * amount) as total')->groupBy('account_id')->pluck('total', 'account_id');
        $entran = $user->moneyTransactions()->whereNotNull('to_account_id')->selectRaw('to_account_id, SUM(amount) as total')->groupBy('to_account_id')->pluck('total', 'to_account_id');

        return $user->moneyAccounts()->orderBy('archived')->orderBy('position')->orderBy('id')->get()->map(fn (MoneyAccount $a) => [
            'id' => $a->id, 'nombre' => $a->name, 'tipo' => $a->kind, 'color' => $a->color, 'inicial' => $a->initial_balance, 'archivada' => $a->archived,
            'saldo' => round($a->initial_balance + (float) ($mov[$a->id] ?? 0) + (float) ($entran[$a->id] ?? 0), 2),
        ])->all();
    }

    /** Todo lo del mes: totales, por categoría, por día y la proyección. */
    public static function mes(User $user, string $mes, string $hoy): array
    {
        $ini = Carbon::parse("{$mes}-01");
        $fin = $ini->copy()->endOfMonth();
        $movs = $user->moneyTransactions()->whereBetween('date', [$ini->toDateString(), $fin->toDateString()])->get();
        $gastos = $movs->where('type', 'gasto');
        $ingresos = $movs->where('type', 'ingreso');

        $porCategoria = $gastos->groupBy('category_id')->map(fn ($l, $k) => ['categoria' => $k ?: null, 'total' => round($l->sum('amount'), 2)])
            ->sortByDesc('total')->values()->all();
        $ingPorCategoria = $ingresos->groupBy('category_id')->map(fn ($l, $k) => ['categoria' => $k ?: null, 'total' => round($l->sum('amount'), 2)])
            ->sortByDesc('total')->values()->all();

        $dias = [];
        $porDia = $gastos->groupBy(fn ($t) => $t->date->toDateString());
        for ($d = $ini->copy(); $d->lte($fin); $d->addDay()) {
            $dias[] = round(($porDia[$d->toDateString()] ?? collect())->sum('amount'), 2);
        }

        // Proyección: a este ritmo, cuánto se gastará en el mes (solo el mes actual)
        $totalGastos = round($gastos->sum('amount'), 2);
        $proyeccion = null;
        if ($hoy >= $ini->toDateString() && $hoy <= $fin->toDateString()) {
            $transcurridos = Carbon::parse($hoy)->day;
            $proyeccion = $transcurridos ? round($totalGastos / $transcurridos * $fin->day, 2) : null;
        }

        return [
            'mes' => $mes,
            'ingresos' => round($ingresos->sum('amount'), 2),
            'gastos' => $totalGastos,
            'ahorrado' => round($movs->where('type', 'ahorro')->sum('amount'), 2),
            'por_categoria' => $porCategoria,
            'ingresos_por_categoria' => $ingPorCategoria,
            'dias' => $dias,
            'proyeccion' => $proyeccion,
            'movimientos' => $movs->sortByDesc(fn ($t) => $t->date->toDateString().str_pad((string) $t->id, 10, '0', STR_PAD_LEFT))->values()->map->json()->all(),
        ];
    }

    /** Ingresos y gastos de los últimos meses (del más viejo al que se está viendo). */
    public static function meses(User $user, string $mes, int $cuantos = 6): array
    {
        $fin = Carbon::parse("{$mes}-01")->endOfMonth();
        $ini = Carbon::parse("{$mes}-01")->subMonths($cuantos - 1);
        $movs = $user->moneyTransactions()->whereIn('type', ['gasto', 'ingreso'])->whereBetween('date', [$ini->toDateString(), $fin->toDateString()])->get()
            ->groupBy(fn ($t) => $t->date->format('Y-m'));
        $lista = [];
        for ($m = $ini->copy(); $m->lte($fin); $m->addMonthNoOverflow()) {
            $l = $movs[$m->format('Y-m')] ?? collect();
            $lista[] = ['mes' => $m->format('Y-m'), 'ingresos' => round($l->where('type', 'ingreso')->sum('amount'), 2), 'gastos' => round($l->where('type', 'gasto')->sum('amount'), 2)];
        }

        return $lista;
    }

    public static function metas(User $user, string $hoy): array
    {
        $ahorrado = $user->moneyTransactions()->where('type', 'ahorro')->selectRaw('goal_id, SUM(amount) as total')->groupBy('goal_id')->pluck('total', 'goal_id');

        return $user->savingsGoals()->orderByRaw('completed_at is not null')->orderBy('id')->get()->map(function (SavingsGoal $g) use ($ahorrado, $hoy) {
            $lleva = round((float) ($ahorrado[$g->id] ?? 0), 2);
            $falta = max(0, $g->target - $lleva);
            $porMes = null;
            if ($g->deadline && $falta > 0) {
                $meses = max(1, (int) ceil(Carbon::parse($hoy)->diffInMonths($g->deadline, false)));
                $porMes = round($falta / $meses, 2);
            }

            return [
                'id' => $g->id, 'nombre' => $g->name, 'meta' => $g->target, 'lleva' => $lleva, 'falta' => $falta,
                'fecha' => $g->deadline?->toDateString(), 'color' => $g->color, 'por_mes' => $porMes, 'lista' => $g->completed_at !== null,
            ];
        })->all();
    }

    public static function deudas(User $user): array
    {
        return $user->debts()->withSum('abonos', 'amount')->orderByRaw('closed_at is not null')->orderBy('due_date')->orderBy('id')->get()->map(fn (Debt $d) => [
            'id' => $d->id, 'tipo' => $d->kind, 'persona' => $d->person, 'monto' => $d->amount,
            'abonado' => round((float) $d->abonos_sum_amount, 2), 'pendiente' => round(max(0, $d->amount - (float) $d->abonos_sum_amount), 2),
            'fecha' => $d->due_date?->toDateString(), 'nota' => $d->note, 'cerrada' => $d->closed_at !== null,
        ])->all();
    }

    /** "$ 1.250.000" con la moneda de la persona (para los avisos). */
    public static function formato(float $monto, string $moneda = 'COP'): string
    {
        $dec = in_array($moneda, self::SIN_DECIMALES, true) ? 0 : 2;
        $txt = number_format($monto, $dec, ',', '.');

        $simbolo = self::simbolos()[$moneda] ?? '$';

        return $moneda === 'EUR' ? "{$txt} €" : "{$simbolo} {$txt}";
    }
}
