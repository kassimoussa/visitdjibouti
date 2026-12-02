@extends('emails.layout')

@section('title', 'Réinitialisation de mot de passe - Visit Djibouti')

@section('header_title', '🔐 Réinitialisation de mot de passe')

@section('styles')
<style>
    .token-box {
        background: #f8f9fa;
        padding: 20px;
        border-radius: 6px;
        border: 2px dashed #dee2e6;
        margin: 20px 0;
        text-align: center;
    }
    .token-box code {
        background: white;
        padding: 10px 20px;
        border-radius: 4px;
        font-size: 16px;
        color: #007bff;
        font-weight: bold;
        display: inline-block;
        letter-spacing: 2px;
    }
    .divider {
        height: 1px;
        background: #dee2e6;
        margin: 30px 0;
    }
</style>
@endsection

@section('content')
    <p>Bonjour <strong>{{ $userName }}</strong>,</p>

    <p>Nous avons reçu une demande de réinitialisation de mot de passe pour votre compte Visit Djibouti.</p>

    <p>Pour réinitialiser votre mot de passe, cliquez sur le bouton ci-dessous :</p>

    <div style="text-align: center;">
        <a href="{{ $resetUrl }}" class="btn">Réinitialiser mon mot de passe</a>
    </div>

    <div class="warning-box">
        <p><strong>⏰ Important :</strong> Ce lien est valable pendant <strong>60 minutes</strong>. Après ce délai, vous devrez faire une nouvelle demande.</p>
    </div>

    <div class="divider"></div>

    <p><strong>Si le bouton ne fonctionne pas,</strong> copiez et collez ce lien dans votre navigateur :</p>

    <div class="token-box">
        <code style="word-break: break-all; letter-spacing: 0;">{{ $resetUrl }}</code>
    </div>

    <div class="info-box">
        <p><strong>🛡️ Sécurité :</strong> Si vous n'avez pas demandé cette réinitialisation, ignorez simplement cet email. Votre mot de passe actuel restera inchangé.</p>
    </div>

    <div class="divider"></div>

    <p><strong>Conseils de sécurité :</strong></p>
    <ul style="color: #6c757d;">
        <li>Utilisez un mot de passe unique et complexe</li>
        <li>Ne partagez jamais votre mot de passe</li>
        <li>Activez l'authentification à deux facteurs si disponible</li>
    </ul>

    <p style="margin-top: 30px;">Si vous avez des questions ou besoin d'aide, n'hésitez pas à nous contacter.</p>
@endsection
