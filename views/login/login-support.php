<?php
// views/login/login_support.php
?>
<!DOCTYPE html>
<html lang="es-MX">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Soporte | RTP-Preventivo</title>
    <link rel="icon" href="/static/img/logos/main_logo.png" type="image/png">
    
    <!-- 🟢 RUTAS DE CSS ORGANIZADAS -->
    <link rel="stylesheet" href="/static/css/base/base_public.css?v=2.1">
    <link rel="stylesheet" href="/static/css/login/login.css">
    <link rel="stylesheet" href="/static/css/login/support.css">
    <link rel="stylesheet" href="/static/css/components/accessibility.css">
</head>
<body>

    <div class="overlay"></div>

    <header class="glass-panel">
        <a href="/" class="header-left" style="text-decoration: none; cursor: pointer;">
            <img src="/static/img/logos/logo-rtp.png" alt="Logo Oficial RTP" class="header-logo">
            <h1>RED DE TRANSPORTE DE PASAJEROS</h1>
        </a>
        
        <div class="header-right">
            <button id="header-login-btn" class="header-btn">Iniciar Sesión</button>
        </div>
    </header>

    <!-- Menú Desplegable del Login -->
    <div id="login-dropdown" class="login-dropdown">
        <form action="/" method="POST">
            <div class="input-group">
                <label for="drop-username">Login:</label>
                <input type="text" id="drop-username" name="username" required autocomplete="off">
            </div>
            <div class="input-group">
                <label for="drop-password">Contraseña:</label>
                <input type="password" id="drop-password" name="password" required>
            </div>
            <button type="submit" class="btn btn-primary" style="width: 100%; margin-top: 10px;">Entrar</button>
        </form>
    </div>

    <main>
        <div class="support-card">
            <h2>Centro de Ayuda RTP</h2>
            <p>Selecciona una de las opciones frecuentes para resolver problemas de acceso al sistema RTP-Preventivo de control de flota.</p>

            <details>
                <summary>He olvidado mi contraseña</summary>
                <div class="faq-content">
                    Por políticas de seguridad, las contraseñas no pueden recuperarse automáticamente por correo. Debes comunicarte con el <strong>Departamento de Informática (Extensión 1234)</strong> o solicitar a tu Jefe de Taller que levante un ticket para el reseteo manual de tus credenciales.
                </div>
            </details>

            <details>
                <summary>Mi usuario aparece bloqueado</summary>
                <div class="faq-content">
                    El sistema bloquea automáticamente las cuentas tras <strong>5 intentos fallidos</strong> de inicio de sesión. El bloqueo es temporal y se liberará tras 5 minutos. Si el problema persiste, contacta al administrador del sistema.
                </div>
            </details>

            <details>
                <summary>¿Cómo solicito acceso para un usuario nuevo?</summary>
                <div class="faq-content">
                    El alta de personal (Mecánicos, Jefes de Taller, Secretarias) debe tramitarse mediante el <strong>Formato Institucional de Acceso a Sistemas</strong>, firmado por Recursos Humanos y entregado físicamente en las oficinas centrales de Informática.
                </div>
            </details>

            <details>
                <summary>¿Puedo acceder a RTP-Preventivo desde mi casa?</summary>
                <div class="faq-content">
                    <strong>No.</strong> Esta es una red tipo Intranet. Por seguridad de los datos de la flota, el acceso está restringido exclusivamente a las computadoras conectadas a la red local de los talleres de RTP y oficinas administrativas.
                </div>
            </details>

            <a href="/" class="back-btn">← Regresar al inicio de sesión</a>
        </div>
    </main>

    <?php 
    @include __DIR__ . '/../components/footer.php';
    @include __DIR__ . '/../components/fab.php';
    @include __DIR__ . '/../components/toast.php';
    ?>

    <!-- 🟢 SCRIPTS DE COMPONENTES -->
    <script src="/static/js/components/theme.js?v=2.1"></script>
    <script src="/static/js/components/cache-control.js"></script>

    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const headerLoginBtn = document.getElementById('header-login-btn');
            const loginDropdown = document.getElementById('login-dropdown');

            if (headerLoginBtn && loginDropdown) {
                headerLoginBtn.addEventListener('click', (e) => {
                    e.stopPropagation();
                    loginDropdown.classList.toggle('show');
                });

                document.addEventListener('click', (e) => {
                    if (loginDropdown.classList.contains('show') && !loginDropdown.contains(e.target) && e.target !== headerLoginBtn) {
                        loginDropdown.classList.remove('show');
                    }
                });
            }
        });
    </script>
</body>
</html>