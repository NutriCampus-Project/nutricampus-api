<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Restablecer contraseña - NutriCampus</title>
</head>
<body style="font-family: Arial, Helvetica, sans-serif; color: #1f2937; background-color: #f9fafb; margin: 0; padding: 24px;">
    <div style="max-width: 520px; margin: 0 auto; background-color: #ffffff; border: 1px solid #e5e7eb; border-radius: 8px; padding: 24px;">
        <h2 style="margin-top: 0; color: #0f766e;">NutriCampus - UNA Puno</h2>
        <p>Hola, <strong>{{ $nombreUsuario }}</strong>:</p>
        <p>Recibimos una solicitud para restablecer la contraseña de tu cuenta. Ingresa el siguiente código en la aplicación:</p>
        <div style="margin: 20px 0; padding: 16px; background-color: #f0fdfa; border: 1px dashed #0f766e; border-radius: 6px; text-align: center;">
            <span style="font-size: 28px; font-weight: bold; letter-spacing: 6px; color: #115e59;">{{ $codigo }}</span>
        </div>
        <p>Este código es válido durante <strong>{{ $minutosValidez }} minutos</strong>.</p>
        <p style="font-size: 13px; color: #6b7280; margin-bottom: 0;">Si no solicitaste cambiar tu contraseña, puedes ignorar este mensaje.</p>
    </div>
</body>
</html>
