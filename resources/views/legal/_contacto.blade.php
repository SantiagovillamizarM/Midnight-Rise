@if (config('legal.correo'))
<p>Escríbenos a <a href="mailto:{{ config('legal.correo') }}">{{ config('legal.correo') }}</a>.</p>
@else
<p>Escríbele a la persona que administra la app.</p>
@endif
