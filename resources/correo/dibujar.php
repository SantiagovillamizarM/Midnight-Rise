<?php
// Dibuja las portadas del correo (portada-*.jpg) con las montañas, las estrellas y Nox de la app.
// Uso: php resources/correo/dibujar.php . CARPETA, y fotografiar cada .html en Chrome a 600×380 con escala 2.
[$_, $raiz, $sal] = $argv;
$ini = file_get_contents("$raiz/resources/views/app/inicio.blade.php");
preg_match_all('/<path class="(lejos|medio|cerca)" d="([^"]+)"/', $ini, $m);
$monte = array_combine($m[1], $m[2]);
preg_match('/<svg class="in-estrellas"[^>]*>(.*?)<\/svg>/s', $ini, $e);
$nox = file_get_contents("$raiz/resources/views/partials/nox.blade.php");
preg_match('/nox-blanco" points="([^"]+)"/', $nox, $cab);
$ojos = function ($c) use ($nox) { preg_match('/data-c="'.$c.'">\s*<g class="nox-ojos">(.*?)<\/g>/s', $nox, $o); return $o[1]; };
$T = [
 'confirmar' => ['cielo' => '#120f33 0%, #2f2460 26%, #6d3f86 48%, #c46a8f 66%, #ffb08a 82%, #ffe0a8 100%', 'l' => '#8a4f86', 'm' => '#4a2f68', 'c' => '#1c1638', 'est' => .55, 'exp' => 'feliz',
   'astro' => '<circle cx="300" cy="205" r="215" fill="url(#h)"/><circle cx="300" cy="205" r="104" fill="url(#sol)"/>', 'halo' => '#ffd9a0'],
 'recuperar' => ['cielo' => '#05060f 0%, #0d1030 34%, #23245e 62%, #4b4596 84%, #8a7fd0 100%', 'l' => '#3b3a7c', 'm' => '#25245a', 'c' => '#141230', 'est' => 1, 'exp' => 'pensativo',
   'astro' => '<circle cx="285" cy="190" r="230" fill="url(#h)"/><g transform="translate(262 172) scale(.9) translate(-200 -200)" filter="url(#b)"><path fill="#dcd8ff" d="M201.1 70A130 130 0 1 0 309 270.9 114 114 0 1 1 201.1 70Z"/></g>', 'halo' => '#a9a6ff'],
];
$chispa = fn ($x, $y, $r) => "<path fill='#fff' d='M$x ".($y-$r)."Q$x $y ".($x+$r)." {$y}Q$x $y $x ".($y+$r)."Q$x $y ".($x-$r)." {$y}Q$x $y $x ".($y-$r)."Z'/>";
foreach ($T as $n => $t) {
  $k = $n === 'confirmar' ? 1.35 : 1.3; $nx = $n === 'confirmar' ? 300 : 352; $ny = $n === 'confirmar' ? 212 : 208;
  $fin = '#0e0c20';
  file_put_contents("$sal/portada-$n.html", "<!doctype html><meta charset=utf-8><style>*{margin:0}body{width:600px;height:380px;overflow:hidden;position:relative;background:linear-gradient({$t['cielo']})}svg{position:absolute;inset:0}p{position:absolute;top:26px;width:100%;text-align:center;color:#fff;font:600 13px 'Segoe UI';letter-spacing:.42em;text-indent:.42em}</style>
<svg width=600 height=380 viewBox='0 0 600 380'><defs>
<radialGradient id=h><stop stop-color='{$t['halo']}' stop-opacity='.62'/><stop offset='.5' stop-color='{$t['halo']}' stop-opacity='.2'/><stop offset=1 stop-color='{$t['halo']}' stop-opacity=0 /></radialGradient>
<linearGradient id=sol x2=0 y2=1><stop stop-color='#fff3cf'/><stop offset=1 stop-color='#ff9f80'/></linearGradient>
<linearGradient id=f x2=0 y2=1><stop stop-color='{$t['c']}'/><stop offset=1 stop-color='$fin'/></linearGradient>
<filter id=b x='-40%' y='-40%' width='180%' height='180%'><feGaussianBlur stdDeviation=12 result=a /><feMerge><feMergeNode in=a /><feMergeNode in=SourceGraphic /></feMerge></filter>
<filter id=s x='-40%' y='-40%' width='180%' height='180%'><feDropShadow dx=0 dy=6 stdDeviation=12 flood-color='#1a1040' flood-opacity='.4'/></filter></defs>
<g fill='#fff' opacity='{$t['est']}' transform='translate(-60 0) scale(1.15)'>{$e[1]}</g><g fill='#fff' opacity='".($t['est'] * .8)."' transform='translate(640 110) scale(-1 1)'>{$e[1]}</g>
".$chispa(92,112,11).$chispa(505,92,14).$chispa(478,158,6).$chispa(136,176,6)."
{$t['astro']}
<g transform='translate(-330 112)'><path fill='{$t['l']}' d='{$monte['lejos']}'/></g>
<g transform='translate($nx $ny) scale($k) translate(-122 -56)' filter='url(#s)'><polygon fill='#f9f9fd' points='{$cab[1]}'/><g fill='#0b0a18'>".$ojos($t['exp'])."</g></g>
<g transform='translate(-430 84)'><path fill='{$t['m']}' d='{$monte['medio']}'/></g>
<g transform='translate(-250 72)'><path fill='url(#f)' d='{$monte['cerca']}'/></g>
<rect y=371 width=600 height=9 fill='$fin'/></svg><p>MIDNIGHT RISE</p>");
}
