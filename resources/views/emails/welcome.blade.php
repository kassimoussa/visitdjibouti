@extends('emails.layout')

@section('title', 'Bienvenue sur Visit Djibouti')

@section('header_title', '🎉 Bienvenue sur Visit Djibouti')

@section('styles')
<style>
    .feature-box {
        background-color: #f8f9fa;
        border-left: 4px solid #007bff;
        padding: 15px;
        margin: 20px 0;
        border-radius: 4px;
    }
    .feature-box ul {
        margin: 10px 0;
        padding-left: 20px;
    }
    .feature-box li {
        margin: 8px 0;
    }
</style>
@endsection

@section('content')
    <p>Bonjour <strong>{{ $userName }}</strong>,</p>

    <div class="highlight-box">
        <h2>Bienvenue dans votre nouvelle aventure !</h2>
        <p style="margin-top: 15px; font-size: 16px;">Merci de rejoindre la communauté Visit Djibouti</p>
    </div>

    <p>Nous sommes ravis de vous accueillir parmi nous ! Votre compte a été créé avec succès et vous pouvez maintenant profiter de toutes les fonctionnalités de notre application.</p>

    <div class="feature-box">
        <strong>🌟 Découvrez tout ce que vous pouvez faire :</strong>
        <ul>
            <li><strong>Explorer les sites touristiques</strong> - Découvrez les merveilles de Djibouti</li>
            <li><strong>Participer aux événements</strong> - Ne manquez aucun événement culturel ou festif</li>
            <li><strong>Enregistrer vos favoris</strong> - Sauvegardez vos lieux et événements préférés</li>
            <li><strong>Réserver vos activités</strong> - Inscrivez-vous facilement aux événements</li>
            <li><strong>Laisser des avis</strong> - Partagez votre expérience avec la communauté</li>
            <li><strong>Trouver des opérateurs touristiques</strong> - Planifiez vos excursions avec des professionnels</li>
        </ul>
    </div>

    <div class="info-box">
        <strong>📱 Votre compte :</strong><br>
        Email : <strong>{{ $email }}</strong><br>
        <p style="margin-top: 10px;">
            Vous pouvez maintenant vous connecter à tout moment avec cet email et votre mot de passe.
        </p>
    </div>

    <div style="text-align: center; margin: 30px 0;">
        <p><strong>Prêt à explorer Djibouti ?</strong></p>
        <p style="color: #666;">Ouvrez l'application Visit Djibouti sur votre appareil mobile et commencez votre aventure !</p>
    </div>

    <div class="info-box">
        <strong>💡 Astuce :</strong><br>
        N'oubliez pas d'activer les notifications push pour être informé des nouveaux événements et des meilleures offres touristiques !
    </div>

    <p style="margin-top: 20px;">
        <strong>Besoin d'aide ?</strong><br>
        Notre équipe est là pour vous accompagner. N'hésitez pas à nous contacter si vous avez des questions ou besoin d'assistance.
    </p>
@endsection
