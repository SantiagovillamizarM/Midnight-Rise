@extends('layouts.legal')

@section('title', 'Política de privacidad')
@section('descripcion', 'Qué datos guarda Midnight Rise, para qué los usa, con quién los comparte y cómo borrarlos.')

@section('content')
<div class="lg-resumen">
    <h2>En resumen</h2>
    <ul>
        <li>Guardamos lo que tú escribes o subes, y lo usamos solo para que la app funcione.</li>
        <li>No vendemos tus datos, no mostramos publicidad y no usamos herramientas de rastreo.</li>
        <li>Puedes descargar tus datos o borrar tu cuenta cuando quieras, desde la app.</li>
    </ul>
</div>

<h2>1. Quién responde por tus datos</h2>
<p>{{ config('legal.responsable') ?: 'Quien administra '.config('app.name') }} es responsable del tratamiento de los datos que guardas en {{ config('app.name') }}.</p>
@include('legal._contacto')

<h2>2. Qué datos guardamos</h2>
<ul>
    <li><strong>Tu cuenta:</strong> nombre, correo y contraseña (cifrada de forma que nadie puede leerla). Si quieres, también usuario, foto, portada, descripción, pronombres y estado.</li>
    <li><strong>Si entras con Google:</strong> tu nombre, tu correo, el identificador de tu cuenta de Google y la dirección de tu foto. No recibimos tu contraseña de Google.</li>
    <li><strong>Recordatorios y calendario:</strong> tareas, eventos, horarios, imágenes y tonos que subas.</li>
    <li><strong>Cuerpo y salud:</strong> peso, medidas y objetivos que escribas, rutinas, entrenos, deporte, comidas y agua.</li>
    <li><strong>Dinero:</strong> cuentas, movimientos, metas, deudas y pagos fijos que anotes. La app no se conecta con tu banco ni te pide claves bancarias.</li>
    <li><strong>Música:</strong> las canciones que subas, tus listas, enlaces de Spotify, cuántas veces oyes cada canción y tus sesiones de enfoque.</li>
    <li><strong>Datos técnicos:</strong> dirección IP, tipo de navegador y última actividad de cada sesión, zona horaria y, si activas los avisos, la dirección que tu navegador usa para recibirlos. El servidor también puede guardar registros de errores.</li>
</ul>

<h2>3. Datos de salud</h2>
<p>El peso, los entrenos y la alimentación pueden considerarse datos sensibles. <strong>No estás obligado a darlos:</strong> puedes usar el resto de la app sin llenar esas secciones. Si los escribes, autorizas que los guardemos para mostrarte tu progreso y hacer los cálculos de la app.</p>

<h2>4. Para qué los usamos</h2>
<ul>
    <li>Mostrarte tu información en todos tus dispositivos.</li>
    <li>Enviarte los avisos que actives.</li>
    <li>Escribirte al correo solo para confirmar tu cuenta o recuperar tu contraseña.</li>
    <li>Hacer los cálculos de la app, como calorías, rachas o saldos.</li>
    <li>Proteger tu cuenta, por ejemplo limitando los intentos de entrar y mostrándote tus sesiones abiertas.</li>
    <li>Encontrar y corregir errores.</li>
</ul>
<p>No los usamos para publicidad ni para crear perfiles comerciales.</p>

<h2>5. Con quién se comparten</h2>
<p>Los demás usuarios no pueden ver lo que guardas. Solo intervienen estos servicios, y con lo necesario para funcionar:</p>
<ul>
    <li><strong>Alojamiento:</strong> la empresa que aloja el servidor donde están la app y sus datos.</li>
    <li><strong>Google:</strong> si eliges entrar con tu cuenta de Google, o si usas tu foto de Google.</li>
    <li><strong>Spotify:</strong> si agregas un enlace. El servidor le pide a Spotify el título y la portada sin enviarle datos de tu cuenta. Al ver la portada o abrir el reproductor, tu navegador se conecta con Spotify, que puede ver tu IP y usar sus propias cookies.</li>
    <li><strong>Avisos:</strong> si los activas, pasan cifrados por el servicio de tu navegador (Google, Apple, Mozilla o Microsoft).</li>
</ul>
<p>Estos servicios tienen sus propias políticas y pueden tratar datos fuera de tu país. También podríamos entregar información si una autoridad competente lo exige conforme a la ley.</p>

<h2>6. Cookies y datos en tu dispositivo</h2>
<p>Usamos solo cookies necesarias: mantener tu sesión, recordarte en el dispositivo, proteger los formularios y saber tu zona horaria. Tu dispositivo también guarda algunas preferencias, como el volumen, y páginas del gym para que abran sin señal. Esas páginas se borran al cerrar sesión.</p>

<h2>7. Cuánto tiempo los guardamos</h2>
<p>Mientras tengas tu cuenta. Los recordatorios de una sola vez que ya marcaste como hechos se borran a los 30 días. Si borras la cuenta, se eliminan tus datos y archivos de la app. Si el servidor tiene copias de seguridad, pueden seguir ahí hasta que esas copias se reemplacen.</p>

<h2>8. Tus derechos</h2>
<p>Puedes conocer, actualizar, corregir y borrar tus datos, pedir prueba de la autorización que diste y retirarla. Casi todo lo haces directamente en la app:</p>
<ul>
    <li><strong>Corregir:</strong> edita tu perfil o cualquier registro.</li>
    <li><strong>Descargar:</strong> Perfil → Cuenta → Descargar mis datos.</li>
    <li><strong>Borrar todo:</strong> Perfil → Cuenta → Borrar mi cuenta.</li>
</ul>
<p>Para cualquier otra solicitud usa el contacto del punto 1. En Colombia, estos derechos están en la Ley 1581 de 2012: respondemos las consultas en máximo 10 días hábiles y los reclamos en máximo 15. Si no quedas conforme, puedes acudir a la Superintendencia de Industria y Comercio.</p>

<h2>9. Seguridad</h2>
<p>Cada cuenta solo puede abrir sus propios datos y las contraseñas nunca se guardan en texto legible. Ningún sistema es infalible: usa una contraseña que no tengas en otro sitio y cierra las sesiones que no reconozcas. Quien administra el servidor puede tener acceso técnico a los datos para mantenerlo.</p>

<h2>10. Menores de edad</h2>
<p>Si eres menor de edad, usa la app solo con el permiso de tu madre, padre o representante. Si crees que un menor la usa sin ese permiso, avísanos y borraremos su cuenta.</p>

<h2>11. Cambios</h2>
<p>Si cambiamos esta política, actualizaremos la fecha de arriba. Si el cambio es importante, lo avisaremos en la app antes de que empiece a aplicar.</p>
@endsection
