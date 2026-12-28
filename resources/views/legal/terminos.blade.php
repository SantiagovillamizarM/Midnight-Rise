@extends('layouts.legal')

@section('title', 'Términos de uso')
@section('descripcion', 'Las reglas para usar Midnight Rise.')

@section('content')
<div class="lg-resumen">
    <h2>En resumen</h2>
    <ul>
        <li>La app te ayuda a organizarte. No reemplaza a un médico, un nutricionista ni un asesor financiero.</li>
        <li>Lo que guardas es tuyo. Sube solo lo que tengas derecho a usar.</li>
        <li>Cuida tu contraseña y guarda una copia de lo que no quieras perder.</li>
    </ul>
</div>

<h2>1. Aceptación</h2>
<p>Al crear una cuenta o usar {{ config('app.name') }} aceptas estos términos y la <a href="/privacidad">política de privacidad</a>. Si no estás de acuerdo, no uses la app. La administra {{ config('legal.responsable') ?: 'la persona responsable de '.config('app.name') }}.</p>

<h2>2. Tu cuenta</h2>
<ul>
    <li>Usa un correo que sea tuyo y datos verdaderos.</li>
    <li>Tu cuenta es personal. Cuida tu contraseña y lo que se haga con ella.</li>
    <li>Si eres menor de edad, necesitas el permiso de tu madre, padre o representante.</li>
</ul>

<h2>3. Salud y ejercicio</h2>
<p>Las rutinas, calorías, pesos sugeridos y demás cálculos son <strong>informativos y aproximados</strong>. No son consejo médico ni nutricional. Consulta a un profesional antes de empezar un plan de ejercicio o de alimentación, sobre todo si tienes una enfermedad, una lesión o estás en embarazo. Si sientes dolor, mareo o malestar, detente y busca ayuda.</p>

<h2>4. Dinero</h2>
<p>La sección de dinero es una libreta para tus cuentas. No mueve dinero, no es un banco y no da asesoría financiera, contable ni de impuestos. Los saldos dependen de lo que tú anotes: compáralos con los de tu banco.</p>

<h2>5. Lo que subes</h2>
<ul>
    <li>Tus canciones, fotos y textos siguen siendo tuyos. Solo nos das permiso para guardarlos y mostrártelos dentro de la app.</li>
    <li>Sube únicamente archivos que tengas derecho a usar. Eres responsable de respetar los derechos de autor.</li>
    <li>Si recibimos un reclamo válido sobre un archivo, podemos retirarlo.</li>
</ul>

<h2>6. Lo que no está permitido</h2>
<ul>
    <li>Entrar o intentar entrar a cuentas o datos de otras personas.</li>
    <li>Subir contenido ilegal o archivos dañinos.</li>
    <li>Sobrecargar, atacar o alterar la app o su servidor.</li>
    <li>Hacerte pasar por otra persona.</li>
</ul>
<p>Podemos suspender o cerrar una cuenta que incumpla estas reglas. Cuando sea posible, avisaremos antes.</p>

<h2>7. Servicios de otros</h2>
<p>Google y Spotify son servicios independientes, con sus propias reglas. No controlamos si una canción suena completa, si deja de estar disponible o si el servicio falla.</p>

<h2>8. Avisos y disponibilidad</h2>
<p>Los avisos dependen de tu dispositivo, tu navegador y tu conexión: pueden llegar tarde o no llegar. <strong>No confíes solo en la app para algo crítico</strong>, como tomar un medicamento o pagar una obligación.</p>
<p>Trabajamos para que la app funcione siempre, pero puede tener errores, interrupciones o pérdida de datos. Descarga de vez en cuando una copia desde Perfil → Cuenta, y conserva los originales de tus fotos y canciones, porque esa copia no los incluye.</p>

<h2>9. Responsabilidad</h2>
<p>La app se ofrece tal como está. Hasta donde la ley lo permita, no respondemos por daños causados por decisiones tomadas con base en sus cálculos, por fallas de servicios de otros o por un uso contrario a estos términos. Nada de esto limita los derechos que la ley te da como consumidor.</p>

<h2>10. Dejar de usarla</h2>
<p>Puedes borrar tu cuenta cuando quieras desde Perfil → Cuenta. Se elimina con todo lo que tiene y no se puede deshacer.</p>

<h2>11. Cambios y ley aplicable</h2>
<p>Podemos actualizar estos términos. Cambiaremos la fecha de arriba y, si el cambio es importante, lo avisaremos en la app antes de que empiece a aplicar. Se rigen por las leyes de Colombia, sin quitarte la protección que te dé la ley del país donde vives.</p>

<h2>12. Contacto</h2>
@include('legal._contacto')
@endsection
