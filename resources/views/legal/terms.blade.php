@extends('legal.layout')

@section('title', 'Términos del servicio')

@section('content')
    <h2>1. El servicio</h2>
    <p>{{ config('app.name') }} permite redactar, programar y publicar contenido en las redes sociales que conectes, y consultar sus respuestas, mensajes y estadísticas. Al crear una cuenta aceptas estos términos.</p>

    <h2>2. Tu cuenta</h2>
    <ul>
        <li>Debes ser mayor de edad y dar información correcta.</li>
        <li>Eres responsable de tu contraseña y de lo que hagan las personas que invites a tu espacio de trabajo.</li>
        <li>Solo puedes conectar cuentas de redes sociales que te pertenezcan o que estés autorizado a gestionar.</li>
    </ul>

    <h2>3. Tu contenido</h2>
    <p>Tu contenido sigue siendo tuyo. Nos autorizas a almacenarlo, adaptarlo técnicamente y enviarlo a las redes que elijas, solo para prestar el servicio. Garantizas que tienes los derechos necesarios sobre lo que publicas.</p>

    <h2>4. Uso no permitido</h2>
    <p>No puedes usar el servicio para enviar spam, suplantar a otras personas, publicar contenido ilegal, vulnerar derechos ajenos, interferir con el sistema ni incumplir las normas de las redes sociales conectadas. Podemos suspender las cuentas que lo hagan.</p>

    <h2>5. Redes sociales de terceros</h2>
    <p>X, Facebook, Instagram, Threads, LinkedIn, Bluesky y Discord son servicios independientes con sus propias condiciones. Pueden cambiar, limitar o retirar funciones, o rechazar una publicación. No controlamos esas decisiones.</p>

    <h2>6. Precio y cancelación</h2>
    <p>Si contratas un plan de pago, el precio y la periodicidad se muestran antes de pagar. La suscripción se renueva automáticamente hasta que la canceles desde los ajustes de suscripción; conservas el acceso hasta el final del periodo pagado. Los derechos de desistimiento y reembolso que te reconozca la ley no se ven afectados.</p>

    <h2>7. Disponibilidad y responsabilidad</h2>
    <p>Trabajamos para que el servicio funcione de forma continua, pero no garantizamos que esté libre de interrupciones o errores. En la medida en que la ley lo permita, nuestra responsabilidad total se limita a lo que hayas pagado en los doce meses anteriores al hecho que la origine.</p>

    <h2>8. Terminación</h2>
    <p>Puedes eliminar tu cuenta cuando quieras. La página <a href="{{ route('legal.data-deletion') }}">Eliminar mis datos</a> explica cómo hacerlo.</p>

    <h2>9. Cambios y ley aplicable</h2>
    <p>Avisaremos por correo o en la aplicación de los cambios importantes antes de que entren en vigor. Estos términos se rigen por las leyes de {{ \App\Support\LegalDetails::get('country') }}, sin perjuicio de los derechos que te correspondan como consumidor.</p>

    <h2>10. Software de terceros</h2>
    <p>Este servicio incluye software modificado de Shoutrrr, © 2026 coolLabs Solutions Kft., distribuido bajo la <a href="https://www.apache.org/licenses/LICENSE-2.0">licencia Apache 2.0</a>. coolLabs no patrocina ni respalda este servicio.</p>
@endsection
