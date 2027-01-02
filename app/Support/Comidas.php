<?php

namespace App\Support;

use App\Models\Food;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Alimentación: catálogo de alimentos, meta diaria (calorías, macros y agua),
 * calorías quemadas en Deporte y Gym, días, semana y racha.
 */
class Comidas
{
    public const COMIDAS = ['desayuno' => 'Desayuno', 'almuerzo' => 'Almuerzo', 'cena' => 'Cena', 'snack' => 'Snacks'];

    public const OBJETIVOS = [
        'bajar' => ['Bajar de peso', 'Comer un poco menos de lo que gastas.'],
        'mantener' => ['Mantenerme', 'Comer lo mismo que gastas.'],
        'subir' => ['Subir / ganar músculo', 'Comer un poco más de lo que gastas.'],
    ];

    /** Cómo es el día sin contar el ejercicio (el ejercicio se suma aparte). */
    public const ACTIVIDAD = [
        'sentado' => ['Casi todo el día sentado', 'Oficina, estudio, computador.', 1.2],
        'ligero' => ['De pie o caminando', 'Clases, tienda, me muevo bastante.', 1.375],
        'activo' => ['Trabajo físico', 'Cargo cosas, construcción, campo.', 1.55],
    ];

    public const UNIDADES = ['g' => 'g', 'ml' => 'ml', 'u' => 'unidad'];

    /** MET del gym (pesas, esfuerzo moderado a fuerte) para estimar lo quemado. */
    public const MET_GYM = 5.0;

    /**
     * Alimentos comunes. Valores aproximados por 100 g (o 100 ml) basados en tablas USDA y
     * la tabla colombiana de composición de alimentos (ICBF).
     * clave => [nombre, unidad, kcal, proteína, carbos, grasa, porciones [[nombre, cantidad]], otros nombres, región (opcional)]
     */
    private const COMUNES = [
        // Cereales, harinas y tubérculos
        'arroz' => ['Arroz blanco cocido', 'g', 130, 2.7, 28.2, 0.3, [['1 taza', 160], ['1/2 taza', 80], ['1 porción', 150]], 'arroz'],
        'arroz_integral' => ['Arroz integral cocido', 'g', 112, 2.3, 23.5, 0.8, [['1 taza', 160], ['1/2 taza', 80]], ''],
        'arepa' => ['Arepa blanca de maíz', 'g', 219, 4.6, 43, 3.2, [['1 arepa mediana', 80], ['1 arepa pequeña', 50]], 'arepa'],
        'arepa_queso' => ['Arepa con queso', 'g', 290, 9, 35, 13, [['1 arepa', 120]], 'arepa rellena'],
        'arepa_huevo' => ['Arepa de huevo', 'g', 280, 8, 25, 16, [['1 arepa', 150]], 'arepa e huevo', 'Caribe'],
        'pan' => ['Pan blanco', 'g', 265, 9, 49, 3.2, [['1 tajada', 28], ['1 pan', 60]], 'pan tajado mogolla'],
        'pan_integral' => ['Pan integral', 'g', 247, 13, 41, 3.4, [['1 tajada', 30]], ''],
        'pandebono' => ['Pandebono', 'g', 330, 10, 38, 15, [['1 pandebono', 50]], '', 'Valle del Cauca'],
        'almojabana' => ['Almojábana', 'g', 330, 11, 35, 16, [['1 almojábana', 60]], ''],
        'bunuelo' => ['Buñuelo', 'g', 370, 9, 37, 21, [['1 buñuelo', 55]], ''],
        'empanada' => ['Empanada frita', 'g', 290, 8, 28, 16, [['1 empanada', 70]], ''],
        'avena' => ['Avena en hojuelas (cruda)', 'g', 379, 13, 68, 6.5, [['1/2 taza', 40], ['3 cucharadas', 30]], 'oats'],
        'granola' => ['Granola', 'g', 471, 10, 64, 20, [['1/2 taza', 55]], ''],
        'cereal' => ['Cereal de maíz (hojuelas)', 'g', 357, 7.5, 84, 0.4, [['1 taza', 30]], 'corn flakes'],
        'pasta' => ['Pasta cocida', 'g', 158, 5.8, 31, 0.9, [['1 taza', 140], ['1 plato', 200]], 'espagueti macarrones'],
        'quinua' => ['Quinua cocida', 'g', 120, 4.4, 21, 1.9, [['1 taza', 185]], 'quinoa'],
        'papa' => ['Papa cocida', 'g', 87, 1.9, 20, 0.1, [['1 papa mediana', 150], ['1 papa pequeña', 80]], 'patata'],
        'papa_frita' => ['Papas a la francesa', 'g', 312, 3.4, 41, 15, [['Porción mediana', 115], ['Porción pequeña', 70]], 'papas fritas'],
        'yuca' => ['Yuca cocida', 'g', 125, 1.2, 30, 0.3, [['1 trozo', 100]], ''],
        'platano_maduro' => ['Plátano maduro frito', 'g', 250, 1.5, 40, 9, [['1 tajada', 40], ['1/2 plátano', 100]], 'maduro tajadas'],
        'platano' => ['Plátano cocido', 'g', 116, 0.8, 31, 0.2, [['1 porción', 100]], 'plátano verde'],
        'patacon' => ['Patacón', 'g', 300, 1.5, 45, 13, [['1 patacón', 45]], 'tostón'],
        'mazorca' => ['Mazorca cocida', 'g', 96, 3.4, 21, 1.5, [['1 mazorca', 100]], 'maíz choclo'],
        'tortilla' => ['Tortilla de maíz', 'g', 218, 5.7, 45, 2.9, [['1 tortilla', 30]], ''],
        'galletas_soda' => ['Galletas de soda', 'g', 421, 9, 74, 9, [['1 paquete', 30]], 'saltinas'],
        'galletas' => ['Galletas dulces', 'g', 480, 6, 68, 21, [['2 galletas', 25]], ''],

        // Proteínas
        'huevo' => ['Huevo', 'g', 143, 12.6, 0.7, 9.5, [['1 huevo', 50], ['2 huevos', 100], ['3 huevos', 150]], 'huevos'],
        'clara' => ['Clara de huevo', 'g', 52, 10.9, 0.7, 0.2, [['1 clara', 33]], ''],
        'pollo' => ['Pechuga de pollo', 'g', 165, 31, 0, 3.6, [['1 porción', 120], ['1 filete', 150]], 'pollo pechuga'],
        'pollo_muslo' => ['Muslo de pollo con piel', 'g', 229, 25, 0, 15, [['1 muslo', 100]], 'pierna pernil'],
        'pollo_asado' => ['Pollo asado con piel', 'g', 239, 27, 0, 14, [['1/4 de pollo', 250]], ''],
        'res' => ['Carne de res magra', 'g', 217, 26, 0, 12, [['1 porción', 120]], 'carne bistec'],
        'carne_molida' => ['Carne molida', 'g', 250, 26, 0, 15, [['1 porción', 100]], ''],
        'cerdo' => ['Lomo de cerdo', 'g', 242, 27, 0, 14, [['1 porción', 120]], 'chuleta'],
        'chicharron' => ['Chicharrón', 'g', 500, 30, 0, 42, [['1 porción', 80]], ''],
        'chorizo' => ['Chorizo', 'g', 455, 24, 2, 38, [['1 chorizo', 75]], ''],
        'salchicha' => ['Salchicha', 'g', 290, 11, 3, 26, [['1 salchicha', 45]], ''],
        'jamon' => ['Jamón', 'g', 145, 21, 1.5, 6, [['1 tajada', 20]], ''],
        'tocino' => ['Tocino', 'g', 541, 37, 1.4, 42, [['1 tira', 8]], 'tocineta'],
        'atun' => ['Atún en agua', 'g', 116, 26, 0, 0.8, [['1 lata', 120]], ''],
        'atun_aceite' => ['Atún en aceite', 'g', 198, 29, 0, 8, [['1 lata', 120]], ''],
        'salmon' => ['Salmón', 'g', 206, 22, 0, 12, [['1 filete', 150]], ''],
        'pescado' => ['Pescado blanco (tilapia)', 'g', 128, 26, 0, 2.7, [['1 filete', 120]], 'mojarra'],
        'camaron' => ['Camarones', 'g', 99, 24, 0.2, 0.3, [['1 porción', 100]], ''],
        'higado' => ['Hígado de res', 'g', 175, 27, 5, 5, [['1 porción', 100]], ''],
        'whey' => ['Proteína whey (polvo)', 'g', 400, 80, 8, 6, [['1 scoop', 30]], 'proteina batido'],
        'tofu' => ['Tofu', 'g', 76, 8, 1.9, 4.8, [['1 porción', 100]], ''],

        // Lácteos
        'leche' => ['Leche entera', 'ml', 61, 3.2, 4.8, 3.3, [['1 vaso', 250], ['1 taza', 240]], ''],
        'leche_descremada' => ['Leche descremada', 'ml', 34, 3.4, 5, 0.1, [['1 vaso', 250]], 'deslactosada light'],
        'yogur' => ['Yogur natural', 'g', 61, 3.5, 4.7, 3.3, [['1 vaso', 200]], 'yogurt'],
        'yogur_griego' => ['Yogur griego natural', 'g', 97, 9, 4, 5, [['1 taza', 170]], 'yogurt'],
        'kumis' => ['Kumis', 'g', 90, 3.5, 13, 3, [['1 vaso', 200]], ''],
        'queso' => ['Queso campesino', 'g', 260, 18, 3, 20, [['1 tajada', 30]], 'queso blanco'],
        'mozzarella' => ['Queso mozzarella', 'g', 300, 22, 2.2, 22, [['1 tajada', 25]], 'queso'],
        'queso_crema' => ['Queso crema', 'g', 342, 6, 4, 34, [['1 cucharada', 15]], ''],

        // Granos
        'frijoles' => ['Fríjoles cocidos', 'g', 127, 8.7, 23, 0.5, [['1 taza', 170], ['1 porción', 150]], 'frijol'],
        'lentejas' => ['Lentejas cocidas', 'g', 116, 9, 20, 0.4, [['1 taza', 200]], ''],
        'garbanzos' => ['Garbanzos cocidos', 'g', 164, 8.9, 27, 2.6, [['1 taza', 165]], ''],
        'arvejas' => ['Arvejas cocidas', 'g', 84, 5.4, 16, 0.2, [['1/2 taza', 80]], 'guisantes'],

        // Frutas
        'banano' => ['Banano', 'g', 89, 1.1, 23, 0.3, [['1 banano', 120]], 'guineo cambur'],
        'manzana' => ['Manzana', 'g', 52, 0.3, 14, 0.2, [['1 manzana', 180]], ''],
        'naranja' => ['Naranja', 'g', 47, 0.9, 12, 0.1, [['1 naranja', 140]], ''],
        'mandarina' => ['Mandarina', 'g', 53, 0.8, 13, 0.3, [['1 mandarina', 90]], ''],
        'mango' => ['Mango', 'g', 60, 0.8, 15, 0.4, [['1 mango', 200]], ''],
        'papaya' => ['Papaya', 'g', 43, 0.5, 11, 0.3, [['1 taza', 145]], ''],
        'pina' => ['Piña', 'g', 50, 0.5, 13, 0.1, [['1 taza', 165]], ''],
        'fresas' => ['Fresas', 'g', 32, 0.7, 7.7, 0.3, [['1 taza', 150]], ''],
        'uvas' => ['Uvas', 'g', 69, 0.7, 18, 0.2, [['1 taza', 150]], ''],
        'sandia' => ['Sandía', 'g', 30, 0.6, 7.6, 0.2, [['1 tajada', 280]], 'patilla'],
        'pera' => ['Pera', 'g', 57, 0.4, 15, 0.1, [['1 pera', 180]], ''],
        'guayaba' => ['Guayaba', 'g', 68, 2.6, 14, 1, [['1 guayaba', 55]], ''],
        'aguacate' => ['Aguacate', 'g', 160, 2, 8.5, 14.7, [['1/2 aguacate', 100], ['1 tajada', 30]], 'palta'],
        'maracuya' => ['Maracuyá', 'g', 97, 2.2, 23, 0.7, [['1 maracuyá', 35]], ''],

        // Verduras
        'tomate' => ['Tomate', 'g', 18, 0.9, 3.9, 0.2, [['1 tomate', 120]], ''],
        'lechuga' => ['Lechuga', 'g', 15, 1.4, 2.9, 0.2, [['1 taza', 50]], ''],
        'zanahoria' => ['Zanahoria', 'g', 41, 0.9, 10, 0.2, [['1 zanahoria', 70]], ''],
        'brocoli' => ['Brócoli', 'g', 35, 2.4, 7.2, 0.4, [['1 taza', 90]], ''],
        'cebolla' => ['Cebolla', 'g', 40, 1.1, 9.3, 0.1, [['1/2 cebolla', 55]], ''],
        'pepino' => ['Pepino', 'g', 15, 0.7, 3.6, 0.1, [['1/2 pepino', 150]], ''],
        'espinaca' => ['Espinaca', 'g', 23, 2.9, 3.6, 0.4, [['1 taza', 30]], ''],
        'ensalada' => ['Ensalada verde (sin aderezo)', 'g', 20, 1.2, 3.5, 0.2, [['1 plato', 150]], 'verduras'],
        'ahuyama' => ['Ahuyama', 'g', 26, 1, 6.5, 0.1, [['1 porción', 100]], 'calabaza zapallo'],
        'champinones' => ['Champiñones', 'g', 22, 3.1, 3.3, 0.3, [['1 taza', 70]], 'hongos'],

        // Grasas, dulces y salsas
        'aceite' => ['Aceite', 'g', 884, 0, 0, 100, [['1 cucharada', 14], ['1 cucharadita', 5]], 'oliva'],
        'mantequilla' => ['Mantequilla', 'g', 717, 0.9, 0.1, 81, [['1 cucharadita', 5], ['1 cucharada', 14]], 'margarina'],
        'mani' => ['Maní', 'g', 567, 26, 16, 49, [['1 puñado', 30]], 'cacahuate'],
        'almendras' => ['Almendras', 'g', 579, 21, 22, 50, [['1 puñado', 30]], 'nueces'],
        'mantequilla_mani' => ['Mantequilla de maní', 'g', 588, 25, 20, 50, [['1 cucharada', 16]], 'crema de maní'],
        'azucar' => ['Azúcar', 'g', 387, 0, 100, 0, [['1 cucharadita', 4], ['1 cucharada', 12]], ''],
        'panela' => ['Panela', 'g', 380, 0.4, 95, 0.1, [['1 trozo', 30]], ''],
        'miel' => ['Miel', 'g', 304, 0.3, 82, 0, [['1 cucharada', 21]], ''],
        'mayonesa' => ['Mayonesa', 'g', 680, 1, 0.6, 75, [['1 cucharada', 14]], ''],
        'salsa_tomate' => ['Salsa de tomate', 'g', 112, 1.3, 26, 0.2, [['1 cucharada', 17]], 'ketchup'],
        'chocolatina' => ['Chocolate con leche (barra)', 'g', 535, 7.7, 59, 30, [['1 barra', 40]], 'chocolatina'],
        'arequipe' => ['Arequipe', 'g', 315, 7, 55, 7.5, [['1 cucharada', 20]], 'dulce de leche cajeta'],
        'bocadillo' => ['Bocadillo de guayaba', 'g', 300, 0.5, 75, 0.1, [['1 bocadillo', 30]], ''],
        'helado' => ['Helado', 'g', 207, 3.5, 24, 11, [['1 bola', 70]], ''],
        'torta' => ['Torta / ponqué', 'g', 380, 5, 52, 17, [['1 porción', 80]], 'pastel bizcocho'],
        'papas_paquete' => ['Papas de paquete', 'g', 536, 7, 53, 35, [['1 paquete', 35]], 'chips'],
        'crispetas' => ['Crispetas', 'g', 450, 9, 60, 20, [['1 bolsa mediana', 60]], 'palomitas'],
        'barra_cereal' => ['Barra de cereal', 'g', 400, 6, 70, 10, [['1 barra', 25]], ''],

        // Bebidas
        'tinto' => ['Café negro (tinto)', 'ml', 2, 0.1, 0, 0, [['1 pocillo', 100], ['1 taza', 240]], 'cafe'],
        'cafe_leche' => ['Café con leche', 'ml', 40, 2, 3.5, 2, [['1 taza', 240]], 'pintado'],
        'chocolate' => ['Chocolate caliente con leche', 'ml', 90, 3.5, 11, 3.5, [['1 taza', 240]], ''],
        'jugo_naranja' => ['Jugo de naranja', 'ml', 45, 0.7, 10.4, 0.2, [['1 vaso', 250]], ''],
        'jugo' => ['Jugo de fruta en agua (con azúcar)', 'ml', 50, 0.2, 12.5, 0, [['1 vaso', 300]], ''],
        'jugo_leche' => ['Jugo de fruta en leche', 'ml', 85, 2.8, 13, 2.5, [['1 vaso', 300]], 'batido'],
        'aguapanela' => ['Aguapanela', 'ml', 60, 0, 15, 0, [['1 vaso', 250]], ''],
        'gaseosa' => ['Gaseosa', 'ml', 42, 0, 10.6, 0, [['1 lata', 350], ['1 botella personal', 400]], 'coca cola soda refresco'],
        'gaseosa_zero' => ['Gaseosa sin azúcar', 'ml', 0.4, 0, 0, 0, [['1 lata', 350]], 'coca cola zero light'],
        'cerveza' => ['Cerveza', 'ml', 43, 0.5, 3.6, 0, [['1 lata', 330]], 'pola'],
        'vino' => ['Vino', 'ml', 85, 0.1, 2.6, 0, [['1 copa', 150]], ''],
        'bebida_deportiva' => ['Bebida hidratante', 'ml', 26, 0, 6.4, 0, [['1 botella', 500]], 'gatorade'],
        'energizante' => ['Bebida energizante', 'ml', 45, 0, 11, 0, [['1 lata', 250]], 'red bull'],

        // Platos y comida rápida
        'arroz_pollo' => ['Arroz con pollo', 'g', 165, 9, 20, 5, [['1 plato', 300]], ''],
        'bandeja_paisa' => ['Bandeja paisa', 'g', 198, 11.7, 13, 11, [['1 plato', 650]], 'fríjoles chicharrón', 'Antioquia'],
        'sancocho' => ['Sancocho', 'g', 70, 5, 7, 2.5, [['1 plato', 450]], 'sopa'],
        'ajiaco' => ['Ajiaco santafereño', 'g', 69, 6.4, 9.1, 0.8, [['1 plato', 450]], 'sopa pollo papa guascas', 'Bogotá'],
        'sopa_verduras' => ['Sopa de verduras', 'g', 35, 1.5, 6, 0.6, [['1 plato', 350]], ''],
        'calentado' => ['Calentado', 'g', 170, 6, 25, 5, [['1 plato', 250]], ''],
        'pericos' => ['Huevos pericos', 'g', 150, 10, 3, 11, [['2 huevos', 130]], 'revueltos'],
        'tamal' => ['Tamal', 'g', 180, 7, 18, 9, [['1 tamal', 400]], ''],
        'pizza' => ['Pizza', 'g', 266, 11, 33, 10, [['1 porción', 107]], ''],
        'hamburguesa' => ['Hamburguesa', 'g', 250, 13, 26, 11, [['1 hamburguesa', 220]], ''],
        'perro' => ['Perro caliente', 'g', 290, 10, 22, 18, [['1 perro', 150]], 'hot dog'],
        'salchipapa' => ['Salchipapa', 'g', 300, 8, 30, 17, [['1 porción', 350]], ''],
        'lasagna' => ['Lasaña', 'g', 165, 9, 16, 7, [['1 porción', 250]], ''],
        'sushi' => ['Sushi', 'g', 150, 6, 28, 2, [['8 piezas', 220]], ''],
        'burrito' => ['Burrito', 'g', 206, 8, 24, 8, [['1 burrito', 220]], ''],
    ];

    /** Todo lo que se puede buscar: lo común, la comida colombiana de cada región y lo de la tienda. */
    public const CATALOGO = [...self::COMUNES, ...ComidasColombia::CATALOGO, ...ComidasTienda::CATALOGO];

    /** Catálogo en el formato que usa el navegador. */
    public static function catalogo(): array
    {
        $lista = [];
        foreach (self::CATALOGO as $k => $a) {
            [$nombre, $unidad, $kcal, $p, $c, $g, $porciones, $otros] = $a;
            $region = $a[8] ?? '';
            $lista[] = [
                'clave' => $k, 'nombre' => $nombre, 'unidad' => $unidad, 'base' => 100,
                'kcal' => $kcal, 'proteina' => $p, 'carbos' => $c, 'grasa' => $g,
                'porciones' => array_map(fn ($x) => ['nombre' => $x[0], 'cantidad' => $x[1]], $porciones),
                'buscar' => Str::lower(Str::ascii(trim("{$nombre} {$otros} ".ComidasColombia::dondeBuscar($region)))),
            ] + ($region ? ['region' => $region] : []);
        }

        return $lista;
    }

    public static function propioJson(Food $f): array
    {
        return [
            'clave' => "u{$f->id}", 'nombre' => $f->name, 'unidad' => $f->unit, 'base' => $f->base_qty,
            'kcal' => $f->kcal, 'proteina' => $f->protein, 'carbos' => $f->carbs, 'grasa' => $f->fat,
            'porciones' => $f->portion_name ? [['nombre' => $f->portion_name, 'cantidad' => $f->portion_qty]] : [],
            'buscar' => Str::lower(Str::ascii($f->name)), 'propio' => true,
        ];
    }

    /**
     * Un alimento por su clave (del catálogo o propio).
     *
     * @return array{nombre: string, unidad: string, base: float, kcal: float, proteina: float, carbos: float, grasa: float}|null
     */
    public static function alimento(User $user, string $clave): ?array
    {
        if (isset(self::CATALOGO[$clave])) {
            [$nombre, $unidad, $kcal, $p, $c, $g] = self::CATALOGO[$clave];

            return ['nombre' => $nombre, 'unidad' => $unidad, 'base' => 100.0, 'kcal' => $kcal, 'proteina' => $p, 'carbos' => $c, 'grasa' => $g];
        }
        if (preg_match('/^u(\d+)$/', $clave, $m) && $f = $user->foods()->find($m[1])) {
            return ['nombre' => $f->name, 'unidad' => $f->unit, 'base' => $f->base_qty, 'kcal' => $f->kcal, 'proteina' => $f->protein, 'carbos' => $f->carbs, 'grasa' => $f->fat];
        }

        return null;
    }

    /** Los números de una cantidad de un alimento, listos para guardar en food_entries. */
    public static function porcion(array $a, float $cantidad): array
    {
        $x = $cantidad / $a['base'];

        return [
            'name' => $a['nombre'], 'qty' => $cantidad, 'unit' => $a['unidad'],
            'kcal' => round($a['kcal'] * $x, 1), 'protein' => round($a['proteina'] * $x, 1),
            'carbs' => round($a['carbos'] * $x, 1), 'fat' => round($a['grasa'] * $x, 1),
        ];
    }

    // ---------- Meta ----------

    /** Lo que se necesita del perfil para calcular la meta (lo mismo que usa el gym). */
    public static function perfil(User $user): array
    {
        $objetivo = $user->nut_goal ?? match ($user->gym_objective) {
            'grasa' => 'bajar',
            'musculo' => 'subir',
            default => 'mantener',
        };

        return [
            'sexo' => $user->gym_sex,
            'nacimiento' => $user->gym_birthdate?->toDateString(),
            'edad' => GymPerfil::edad($user),
            'altura' => $user->gym_height,
            'peso' => GymPerfil::peso($user),
            'actividad' => $user->nut_activity ?? 'sentado',
            'objetivo' => $objetivo,
            'menor' => GymPerfil::esMenor($user),
            'listo' => $user->nut_setup_at !== null,
        ];
    }

    /**
     * Meta diaria (sin el ejercicio): calorías con Mifflin-St Jeor × actividad y el ajuste del objetivo;
     * proteína por kg de peso; grasa ~27 % de las calorías; carbos con lo que queda. Lo escrito a mano manda.
     */
    public static function meta(User $user): array
    {
        $p = self::perfil($user);
        $completo = $p['sexo'] && $p['edad'] && $p['altura'] && $p['peso'];
        $kg = $p['peso'] ?? Deportes::PESO_POR_DEFECTO;
        $nota = null;

        if ($completo) {
            $bmr = 10 * $kg + 6.25 * $p['altura'] - 5 * $p['edad'] + ($p['sexo'] === 'mujer' ? -161 : 5);
            $gasto = $bmr * self::ACTIVIDAD[$p['actividad']][2];
            $objetivo = $p['objetivo'];
            if ($p['menor'] && $objetivo === 'bajar') {
                // En crecimiento no se recomienda comer de menos sin un profesional
                $objetivo = 'mantener';
                $nota = 'Como estás creciendo, la meta no baja de lo que gastas. Para bajar de peso, consulta con un profesional.';
            }
            $kcal = $gasto * ['bajar' => 0.8, 'mantener' => 1.0, 'subir' => 1.1][$objetivo];
            $kcal = max($kcal, $p['sexo'] === 'mujer' ? 1200 : 1500);
            $proteinaKg = $p['menor'] ? 1.2 : ['bajar' => 2.0, 'mantener' => 1.6, 'subir' => 1.8][$objetivo];
        } else {
            $gasto = null;
            $kcal = 2000;
            $proteinaKg = 1.6;
        }

        $auto = (int) (round($kcal / 10) * 10);
        $kcal = $user->nut_kcal ?: $auto;
        $proteina = $user->nut_protein ?: (int) round($kg * $proteinaKg);
        $grasa = $user->nut_fat ?: (int) round($kcal * 0.27 / 9);
        $carbos = $user->nut_carbs ?: (int) max(0, round(($kcal - $proteina * 4 - $grasa * 9) / 4));
        $vaso = $user->nut_glass_ml ?: 250;

        return [
            'kcal' => $kcal, 'proteina' => $proteina, 'carbos' => $carbos, 'grasa' => $grasa,
            'agua' => $user->nut_water ?: (int) min(16, max(6, round($kg * 35 / $vaso))),
            'vaso_ml' => $vaso,
            'auto' => $auto, 'gasto' => $gasto ? (int) round($gasto) : null,
            'manual' => ['kcal' => (bool) $user->nut_kcal, 'proteina' => (bool) $user->nut_protein, 'carbos' => (bool) $user->nut_carbs, 'grasa' => (bool) $user->nut_fat, 'agua' => (bool) $user->nut_water],
            'completo' => (bool) $completo,
            'nota' => $nota,
        ];
    }

    // ---------- Ejercicio ----------

    /**
     * Calorías quemadas ese día: las sesiones de Deporte y los entrenos del gym (MET 5 × kg × horas).
     *
     * @return array{deporte: int, gym: int, total: int}
     */
    public static function quemadas(User $user, string $fecha): array
    {
        $deporte = (int) $user->sportSessions()->where('planned', false)->whereDate('date', $fecha)->sum('calories');

        $zona = Zona::actual();
        $ini = Carbon::createFromFormat('Y-m-d H:i:s', "{$fecha} 00:00:00", $zona)->utc();
        $kg = Deportes::peso($user, $fecha)['kg'];
        $gym = (int) round($user->workouts()->whereNotNull('finished_at')
            ->whereBetween('started_at', [$ini, $ini->copy()->addDay()])->get()
            ->sum(fn ($w) => self::MET_GYM * $kg * min($w->minutos(), 180) / 60));

        return ['deporte' => $deporte, 'gym' => $gym, 'total' => $deporte + $gym];
    }

    // ---------- Días ----------

    /** Totales de un grupo de entradas. */
    public static function totales($entradas): array
    {
        return [
            'kcal' => (int) round($entradas->sum('kcal')),
            'proteina' => round($entradas->sum('protein'), 1),
            'carbos' => round($entradas->sum('carbs'), 1),
            'grasa' => round($entradas->sum('fat'), 1),
        ];
    }

    public static function dia(User $user, string $fecha): array
    {
        $entradas = $user->foodEntries()->whereDate('date', $fecha)->orderBy('id')->get();
        $comidas = [];
        foreach (array_keys(self::COMIDAS) as $c) {
            $comidas[$c] = $entradas->where('meal', $c)->values()->map->json()->all();
        }

        return [
            'fecha' => $fecha,
            'comidas' => $comidas,
            'totales' => self::totales($entradas),
            'agua' => (int) ($user->waterDays()->whereDate('date', $fecha)->value('glasses') ?? 0),
            'quemadas' => self::quemadas($user, $fecha),
        ];
    }

    /** Los últimos días hasta $hasta (de más viejo a más nuevo), para la gráfica y los promedios. */
    public static function semana(User $user, string $hasta, int $dias = 7): array
    {
        $fin = Carbon::parse($hasta);
        $ini = $fin->copy()->subDays($dias - 1);
        $entradas = $user->foodEntries()->whereBetween('date', [$ini->toDateString(), $fin->toDateString()])->get()
            ->groupBy(fn ($e) => $e->date->toDateString());
        $agua = $user->waterDays()->whereBetween('date', [$ini->toDateString(), $fin->toDateString()])->get()
            ->keyBy(fn ($w) => $w->date->toDateString());
        $lista = [];
        for ($d = $ini->copy(); $d->lte($fin); $d->addDay()) {
            $f = $d->toDateString();
            $lista[] = ['fecha' => $f, 'registros' => count($entradas[$f] ?? []), 'agua' => $agua[$f]->glasses ?? 0]
                + self::totales($entradas[$f] ?? collect());
        }

        return $lista;
    }

    /** Días seguidos registrando comida (cuenta hoy si ya registró; si no, desde ayer). */
    public static function racha(User $user, string $hoy): int
    {
        $fechas = $user->foodEntries()->where('date', '>=', Carbon::parse($hoy)->subDays(400)->toDateString())
            ->distinct()->pluck('date')->map(fn ($d) => Carbon::parse($d)->toDateString())->flip();
        $d = Carbon::parse($hoy);
        if (! isset($fechas[$d->toDateString()])) {
            $d->subDay();
        }
        $n = 0;
        while (isset($fechas[$d->toDateString()])) {
            $n++;
            $d->subDay();
        }

        return $n;
    }

    /** Los alimentos que más registra (para tenerlos a mano), con la última cantidad que usó. */
    public static function frecuentes(User $user, string $hoy): array
    {
        return $user->foodEntries()->whereNotNull('food')->where('date', '>=', Carbon::parse($hoy)->subDays(60)->toDateString())
            ->orderByDesc('id')->get(['food', 'qty'])->groupBy('food')
            ->sortByDesc(fn ($l) => $l->count())->take(12)
            ->map(fn ($l, $k) => ['clave' => $k, 'cantidad' => $l->first()->qty, 'veces' => $l->count()])->values()->all();
    }
}
