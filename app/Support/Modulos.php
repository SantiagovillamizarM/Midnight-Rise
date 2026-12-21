<?php

namespace App\Support;

/**
 * Los módulos de la app, en un solo lugar: de aquí salen las rutas,
 * la barra lateral (PC), la barra de abajo (celular) y las tarjetas de Inicio.
 *
 * - listo: false → la página muestra "En construcción" con lo que traerá.
 * - movil: true  → aparece directo en la barra de abajo del celular
 *                  (los demás quedan en "Más").
 */
class Modulos
{
    /** Grupos de la barra lateral, en orden. */
    public const GRUPOS = [
        'hoy' => 'Tu día',
        'cuerpo' => 'Cuerpo',
        'vida' => 'Vida',
    ];

    /** @return array<string, array{nombre: string, icono: string, grupo: string, descripcion: string, planes: list<string>, listo: bool, movil: bool}> */
    public static function todos(): array
    {
        return [
            'inicio' => [
                'nombre' => 'Inicio',
                'icono' => 'casa',
                'grupo' => 'hoy',
                'descripcion' => 'Tu resumen del día.',
                'planes' => [],
                'listo' => true,
                'movil' => true,
            ],
            'recordatorios' => [
                'nombre' => 'Recordatorios',
                'icono' => 'check',
                'grupo' => 'hoy',
                'descripcion' => 'Lo que tienes pendiente.',
                'planes' => [],
                'listo' => true,
                'movil' => true,
            ],
            'calendario' => [
                'nombre' => 'Calendario',
                'icono' => 'calendario',
                'grupo' => 'hoy',
                'descripcion' => 'Tus días, eventos y hábitos.',
                'planes' => ['Vista de semana y de mes', 'Eventos con aviso', 'Racha de hábitos día a día'],
                'listo' => false,
                'movil' => false,
            ],
            'gym' => [
                'nombre' => 'Gym',
                'icono' => 'pesa',
                'grupo' => 'cuerpo',
                'descripcion' => 'Rutinas, series y progreso.',
                'planes' => ['Rutinas por día (pierna, empuje, jalón…)', 'Registro de series, peso y repeticiones', 'Gráfica de progreso por ejercicio'],
                'listo' => false,
                'movil' => true,
            ],
            'deporte' => [
                'nombre' => 'Deporte',
                'icono' => 'rayo',
                'grupo' => 'cuerpo',
                'descripcion' => 'Entrenos, partidos y marcas.',
                'planes' => ['Registro de entrenos y partidos', 'Tus mejores marcas', 'Tiempo, distancia y sensaciones'],
                'listo' => false,
                'movil' => false,
            ],
            'alimentacion' => [
                'nombre' => 'Alimentación',
                'icono' => 'hoja',
                'grupo' => 'cuerpo',
                'descripcion' => 'Comidas, agua y macros.',
                'planes' => ['Comidas del día', 'Vasos de agua', 'Calorías y macros contra tu meta'],
                'listo' => false,
                'movil' => false,
            ],
            'dinero' => [
                'nombre' => 'Dinero',
                'icono' => 'moneda',
                'grupo' => 'vida',
                'descripcion' => 'Gastos, ingresos y ahorro.',
                'planes' => ['Gastos e ingresos por categoría', 'Presupuesto del mes', 'Metas de ahorro'],
                'listo' => false,
                'movil' => true,
            ],
            'musica' => [
                'nombre' => 'Música',
                'icono' => 'nota',
                'grupo' => 'vida',
                'descripcion' => 'Para entrenar y concentrarte.',
                'planes' => ['Listas para entrenar, enfocarte y dormir', 'Acceso rápido desde el gym', 'Temporizador de enfoque con música'],
                'listo' => false,
                'movil' => false,
            ],
        ];
    }

    /** @return array{nombre: string, icono: string, grupo: string, descripcion: string, planes: list<string>, listo: bool, movil: bool}|null */
    public static function buscar(string $slug): ?array
    {
        return self::todos()[$slug] ?? null;
    }

    /** Dirección de un módulo: Inicio es /app, los demás /app/{slug}. */
    public static function url(string $slug): string
    {
        return $slug === 'inicio' ? '/app' : '/app/'.$slug;
    }
}
