@extends('legal.layout')

@section('title', 'Política de privacidad')

@section('content')
    <p>Esta política explica qué datos trata {{ config('app.name') }}, para qué y qué puedes hacer con ellos. El responsable del tratamiento es {{ \App\Support\LegalDetails::get('company') }}.</p>

    <h2>1. Datos que tratamos</h2>
    <ul>
        <li><strong>Tu cuenta:</strong> nombre, correo, foto y contraseña (guardada de forma irreversible).</li>
        <li><strong>Redes conectadas:</strong> identificador, nombre y foto de la cuenta, y las credenciales de acceso que concede cada red, que se guardan cifradas.</li>
        <li><strong>Contenido:</strong> publicaciones, borradores, imágenes, videos y menciones que guardes.</li>
        <li><strong>Interacciones:</strong> métricas, comentarios y, si autorizas ese permiso, mensajes directos de las cuentas conectadas. Incluyen datos de las personas que te escriben.</li>
        <li><strong>Contactos y campañas</strong> que registres en el espacio de trabajo.</li>
        <li><strong>Datos técnicos:</strong> dirección IP, navegador, sesión y registros de uso y de errores.</li>
        <li><strong>Pagos:</strong> si contratas un plan, los datos de tu tarjeta los trata el proveedor de pagos; nosotros solo recibimos el estado de la suscripción y datos parciales de la tarjeta.</li>
    </ul>

    <h2>2. Para qué los usamos</h2>
    <p>Para prestar el servicio que contratas (publicar, mostrar respuestas y estadísticas, y enviarte avisos), mantenerlo seguro, corregir errores, cobrar los planes y cumplir obligaciones legales. No vendemos tus datos ni usamos los datos obtenidos de las redes sociales para publicidad.</p>

    <h2>3. Con quién los compartimos</h2>
    <ul>
        <li>Con las redes sociales que conectes, para publicar y leer lo que autorices.</li>
        <li>Con proveedores que necesitamos para funcionar: alojamiento, almacenamiento, correo y, cuando estén activos, pagos, control de errores y buscador de GIF. Lista actual: {{ \App\Support\LegalDetails::get('providers') }}.</li>
        <li>Con autoridades, cuando la ley lo exija.</li>
    </ul>

    <h2>4. Datos de Meta (Facebook, Instagram y Threads)</h2>
    <p>Accedemos solo a los permisos que apruebas y los usamos únicamente para mostrarte y gestionar tus propias páginas y cuentas. Puedes retirar el acceso desconectando la cuenta aquí o desde los ajustes de Meta.</p>

    <h2>5. Cuánto tiempo los conservamos</h2>
    <p>Mientras tu cuenta esté activa. Al desconectar una red se eliminan sus credenciales de inmediato. Al eliminar tu cuenta o un espacio de trabajo se eliminan sus datos, y desaparecen de las copias de seguridad en un máximo de {{ config('legal.backup_retention_days') }} días. Podemos conservar los datos de facturación el tiempo que exija la ley.</p>

    <h2>6. Tus derechos</h2>
    <p>Puedes pedir acceso, rectificación, eliminación, copia u oposición al tratamiento de tus datos escribiendo a {{ \App\Support\LegalDetails::get('email') }}. También puedes reclamar ante la autoridad de protección de datos de tu país.</p>

    <h2>7. Cookies</h2>
    <p>Usamos solo las cookies necesarias para mantener tu sesión, proteger los formularios y recordar tus preferencias de apariencia.</p>

    <h2>8. Seguridad</h2>
    <p>Ciframos las conexiones y las credenciales de las redes, limitamos el acceso a los datos y hacemos copias de seguridad diarias. Si ocurre un incidente que te afecte, te avisaremos según exija la ley.</p>
@endsection
