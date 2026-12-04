@extends('mcp.layout')

@section('title', 'Iniciar sesión')

@section('content')
    <h1>Iniciar sesión con Petty Joyas</h1>
    <p class="lead">Para conectar Claude, entrá con tu usuario de administrador del panel.</p>

    @if ($errors->any())
        <div class="error">{{ $errors->first() }}</div>
    @endif

    <form method="POST" action="{{ route('mcp.login.submit') }}">
        @csrf
        <label for="email">Email</label>
        <input id="email" type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username">

        <label for="password">Contraseña</label>
        <input id="password" type="password" name="password" required autocomplete="current-password">

        <button type="submit" class="btn">Ingresar</button>
    </form>

    <p class="note">Solo administradores. Tu contraseña no se comparte con Claude.</p>
@endsection
