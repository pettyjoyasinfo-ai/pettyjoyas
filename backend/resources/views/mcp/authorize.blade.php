@extends('mcp.layout')

@section('title', 'Autorizar')

@section('content')
    <h1>¿Conectar {{ $client->name }}?</h1>
    <p class="lead">Estás conectado como <strong>{{ $user->name }}</strong> ({{ $user->email }}).</p>

    <p style="margin:0 0 8px;font-weight:600;font-size:14px">Va a poder, en tu nombre:</p>
    <ul class="perms">
        <li>Ver los productos, su stock y sus categorías.</li>
        <li>Cambiar precios y stock.</li>
        <li>Dar de alta productos, editarlos, ocultarlos y darlos de baja (archivar).</li>
    </ul>
    <p class="note" style="text-align:left;margin-top:8px">Cada cambio queda registrado con tu usuario. Podés quitar el acceso desde Claude (Conectores) cuando quieras.</p>

    <div class="row">
        <form method="POST" action="{{ route('passport.authorizations.deny') }}">
            @csrf
            @method('DELETE')
            <input type="hidden" name="state" value="">
            <input type="hidden" name="client_id" value="{{ $client->id }}">
            <input type="hidden" name="auth_token" value="{{ $authToken }}">
            <button type="submit" class="btn secondary">Cancelar</button>
        </form>
        <form method="POST" action="{{ route('passport.authorizations.approve') }}">
            @csrf
            <input type="hidden" name="state" value="">
            <input type="hidden" name="client_id" value="{{ $client->id }}">
            <input type="hidden" name="auth_token" value="{{ $authToken }}">
            <button type="submit" class="btn">Autorizar</button>
        </form>
    </div>

    <form method="POST" action="{{ route('mcp.logout') }}" style="margin-top:6px">
        @csrf
        <button type="submit" class="btn secondary" style="border:none;font-weight:400;font-size:13px;color:#6b6b6b">No soy {{ $user->name }}: usar otra cuenta</button>
    </form>
@endsection
