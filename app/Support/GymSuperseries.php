<?php

namespace App\Support;

/**
 * Superseries: cada ejercicio dice si va junto con el de arriba. De ahí salen los grupos
 * (A, B, C…) con su orden dentro (A1, A2…). El primer ejercicio nunca va "junto".
 */
class GymSuperseries
{
    /**
     * @param  list<bool>  $juntos  en orden: ¿va en superserie con el anterior?
     * @return list<?string> etiqueta de cada uno ("A1", "A2"…) o null si va solo
     */
    public static function etiquetas(array $juntos): array
    {
        $juntos = array_values($juntos);
        $etiquetas = array_fill(0, count($juntos), null);
        $letra = 0;
        $i = 0;
        while ($i < count($juntos)) {
            $fin = $i;
            while ($fin + 1 < count($juntos) && $juntos[$fin + 1]) {
                $fin++;
            }
            if ($fin > $i) {
                $l = self::letra($letra++);
                for ($k = $i; $k <= $fin; $k++) {
                    $etiquetas[$k] = $l.($k - $i + 1);
                }
            }
            $i = $fin + 1;
        }

        return $etiquetas;
    }

    /** A, B… Z, AA, AB… */
    public static function letra(int $n): string
    {
        $s = '';
        do {
            $s = chr(65 + $n % 26).$s;
            $n = intdiv($n, 26) - 1;
        } while ($n >= 0);

        return $s;
    }

    /** El primero nunca va "junto" (no tiene con quién). */
    public static function normalizar(array $juntos): array
    {
        $juntos = array_map(fn ($j) => (bool) $j, array_values($juntos));
        if ($juntos) {
            $juntos[0] = false;
        }

        return $juntos;
    }
}
