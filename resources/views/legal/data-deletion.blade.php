@extends('legal.layout')

@section('title', 'Eliminar mis datos')

@section('content')
    <h2>Desconectar una red social</h2>
    <p>Entra en <strong>Cuentas</strong>, abre el menú de la cuenta y elige <strong>Desconectar</strong>. Las credenciales de esa red se eliminan de inmediato.</p>
    <p>En Facebook, Instagram y Threads también puedes retirar el acceso desde los ajustes de Meta, en <strong>Aplicaciones y sitios web</strong>.</p>

    <h2>Eliminar un espacio de trabajo</h2>
    <p>El propietario puede hacerlo en <strong>Ajustes del espacio de trabajo → Zona de peligro</strong>. Se eliminan sus cuentas conectadas, publicaciones, archivos, mensajes y estadísticas.</p>

    <h2>Eliminar tu cuenta</h2>
    <p>Entra en <strong>Ajustes → Perfil → Eliminar cuenta</strong> y confirma con tu contraseña. Si compartes un espacio de trabajo del que eres propietario, primero debes transferirlo o eliminarlo.</p>

    <h2>Si no puedes entrar</h2>
    <p>Escribe a {{ \App\Support\LegalDetails::get('email') }} desde el correo de tu cuenta e indica qué quieres eliminar. Te responderemos en un máximo de 30 días.</p>

    <h2>Qué ocurre después</h2>
    <p>Los datos desaparecen de las copias de seguridad en un máximo de {{ config('legal.backup_retention_days') }} días. Lo que ya se publicó en una red social sigue allí hasta que lo borres en esa red.</p>
@endsection
