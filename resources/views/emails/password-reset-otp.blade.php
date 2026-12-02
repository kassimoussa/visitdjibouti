@extends('emails.layout')

@section('title', 'Code de réinitialisation de mot de passe')

@section('header_title', '🔐 Réinitialisation de mot de passe')

@section('styles')
<style>
    .otp-code {
        font-size: 48px;
        font-weight: bold;
        letter-spacing: 10px;
        margin: 10px 0;
        font-family: 'Courier New', monospace;
    }
    .otp-label {
        font-size: 14px;
        opacity: 0.9;
        margin-bottom: 10px;
    }
</style>
@endsection

@section('content')
    <p>Bonjour <strong>{{ $userName }}</strong>,</p>

    <p>Nous avons reçu une demande de réinitialisation de mot de passe pour votre compte Visit Djibouti.</p>

    <div class="highlight-box">
        <div class="otp-label">VOTRE CODE DE VÉRIFICATION</div>
        <div class="otp-code">{{ $otp }}</div>
        <div class="otp-label">Valide pendant 15 minutes</div>
    </div>

    <div class="info-box">
        <strong>Comment utiliser ce code :</strong>
        <ol style="margin: 10px 0;">
            <li>Ouvrez l'application Visit Djibouti sur votre appareil mobile</li>
            <li>Accédez à la page de réinitialisation de mot de passe</li>
            <li>Entrez le code ci-dessus</li>
            <li>Créez votre nouveau mot de passe</li>
        </ol>
    </div>

    <div class="warning-box">
        <strong>⚠️ Attention :</strong>
        <ul style="margin: 10px 0;">
            <li>Ce code est valide pendant <strong>15 minutes</strong> uniquement</li>
            <li>Ne partagez jamais ce code avec qui que ce soit</li>
            <li>L'équipe Visit Djibouti ne vous demandera jamais ce code</li>
            <li>Vous avez <strong>3 tentatives</strong> maximum pour entrer le bon code</li>
        </ul>
    </div>

    <p style="margin-top: 20px;">
        <strong>Vous n'avez pas demandé cette réinitialisation ?</strong><br>
        Si vous n'êtes pas à l'origine de cette demande, ignorez simplement cet email.
        Votre mot de passe restera inchangé et ce code expirera automatiquement.
    </p>
@endsection
