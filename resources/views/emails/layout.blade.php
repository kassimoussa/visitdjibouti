<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', 'Visit Djibouti')</title>
    <style>
        body {
            font-family: 'Arial', sans-serif;
            line-height: 1.6;
            color: #333;
            max-width: 600px;
            margin: 0 auto;
            padding: 20px;
            background-color: #f4f4f4;
        }
        .container {
            background-color: #ffffff;
            border-radius: 8px;
            padding: 30px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        .header {
            text-align: left;
            padding-bottom: 20px;
            border-bottom: 2px solid #007bff;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
        }
        .header img {
            max-width: 60px;
            height: auto;
            margin-right: 15px;
            margin-bottom: 0;
        }
        .header h1 {
            color: #007bff;
            margin: 0;
            font-size: 20px;
            line-height: 1.2;
        }
        .content {
            padding: 10px 0;
        }
        /* Utility classes for common elements */
        .highlight-box {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            text-align: center;
            padding: 30px;
            border-radius: 8px;
            margin: 30px 0;
        }
        .highlight-box h2 {
            margin: 0;
            font-size: 24px;
            color: white;
        }
        .info-box {
            background-color: #e7f3ff;
            border-left: 4px solid #007bff;
            padding: 15px;
            margin: 20px 0;
            border-radius: 4px;
        }
        .warning-box {
            background-color: #fff3cd;
            border-left: 4px solid #ffc107;
            padding: 15px;
            margin: 20px 0;
            border-radius: 4px;
        }
        .success-box {
            background-color: #d1e7dd;
            border-left: 4px solid #198754;
            padding: 15px;
            margin: 20px 0;
            border-radius: 4px;
        }
        .btn {
            display: inline-block;
            background-color: #007bff;
            color: white;
            padding: 12px 30px;
            text-decoration: none;
            border-radius: 5px;
            margin: 20px 0;
            font-weight: bold;
            text-align: center;
        }
        .footer {
            text-align: left;
            padding-top: 20px;
            border-top: 1px solid #ddd;
            font-size: 12px;
            color: #666;
            margin-top: 30px;
        }
        /* Custom styles from child templates */
        @yield('styles')
    </style>
</head>
<body>
    <div class="container">
        <div class="header" style="text-align: left; padding-bottom: 20px; border-bottom: 2px solid #007bff; margin-bottom: 20px; display: flex; align-items: center;">
            {{-- Use absolute URL for images to ensure they load in email clients --}}
            <img src="{{ config('app.url') }}/images/logo_visitdjibouti.png" alt="Visit Djibouti" style="max-width: 90px; height: auto; margin-right: 15px; margin-bottom: 0;">
            <h1 style="color: #007bff; margin: 0; font-size: 20px; line-height: 1.2;">@yield('header_title')</h1>
        </div>

        <div class="content">
            @yield('content')
        </div>

        <div class="footer">
            <p>
                Cet email a été envoyé par <strong>Visit Djibouti</strong><br>
                Pour toute question, contactez-nous à <a href="mailto:appsupport@visitdjibouti.dj">appsupport@visitdjibouti.dj</a>
            </p>
            <p style="margin-top: 10px; color: #999;">
                © {{ date('Y') }} Visit Djibouti - Office National du Tourisme de Djibouti
            </p>
        </div>
    </div>
</body>
</html>
