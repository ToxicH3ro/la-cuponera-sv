<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/app/helpers/auth.php';

try {
    requerirRol('empresa');
} catch (AuthenticationException $e) {
    header('Location: login.php');
    exit;
} catch (AuthorizationException $e) {
    http_response_code(403);
    exit('Solo las empresas pueden canjear cupones.');
}

$metodo = $_SERVER['REQUEST_METHOD'];

if (!in_array($metodo, ['GET', 'POST'], true)) {
    header('Allow: GET, POST');
    http_response_code(405);
    exit;
}

header('Cache-Control: no-store');

require_once dirname(__DIR__) . '/app/services/CanjeService.php';

$_SESSION['csrf_canje'] ??= bin2hex(random_bytes(32));

if ($metodo === 'POST') {
    $token = $_POST['csrf_token'] ?? '';

    if (
        !is_string($token)
        || !hash_equals($_SESSION['csrf_canje'], $token)
    ) {
        http_response_code(403);
        exit('El formulario ha caducado. Recarga la página.');
    }

    $_SESSION['csrf_canje'] = bin2hex(random_bytes(32));

    try {
        $codigo = $_POST['codigo'] ?? '';

        if (!is_string($codigo)) {
            throw new InvalidArgumentException(
                'El código enviado no es válido.'
            );
        }

        $usuario = obtenerUsuarioAutenticado();

        require_once dirname(__DIR__) . '/app/config/database.php';

        $resultado = (new CanjeService($pdo))->canjear(
            (int) $usuario['id'],
            $codigo
        );

        $_SESSION['resultado_canje'] = [
            'tipo' => 'exito',
            'datos' => $resultado,
        ];
    } catch (InvalidArgumentException | DomainException $e) {
        $_SESSION['resultado_canje'] = [
            'tipo' => 'error',
            'mensaje' => $e->getMessage(),
        ];
    } catch (Throwable $e) {
        error_log(
            '[La Cuponera SV] Error al canjear cupón: '
            . $e->getMessage()
        );

        $_SESSION['resultado_canje'] = [
            'tipo' => 'error',
            'mensaje' => 'No fue posible procesar el canje. Inténtalo nuevamente.',
        ];
    }

    header('Location: canjear-cupon.php', true, 303);
    exit;
}

$resultado = $_SESSION['resultado_canje'] ?? null;
unset($_SESSION['resultado_canje']);

function escaparCanje(string $valor): string
{
    return htmlspecialchars(
        $valor,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Canjear cupón | La Cuponera SV</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <style>
        .canje-card {
            max-width: 700px;
            margin: 24px auto;
            padding: 24px;
        }

        .canje-card input {
            width: 100%;
            box-sizing: border-box;
        }

        .canje-card .auth-button {
            width: 100%;
            margin-top: 16px;
        }

        .canje-detalle {
            overflow-wrap: anywhere;
        }

        .canje-detalle dt {
            margin-top: 12px;
            font-weight: 700;
        }

        .canje-detalle dd {
            margin: 4px 0 0;
        }
    </style>
</head>
<body class="auth-body">
    <main class="company-list-container">
        <header class="dashboard-topbar">
            <a class="dashboard-brand" href="dashboard.php">
                LA CUPONERA SV
            </a>
            <a class="dashboard-logout" href="dashboard.php">
                Volver al panel
            </a>
        </header>

        <section class="company-list-content">
            <div class="auth-card canje-card">
                <h1>Canjear cupón</h1>
                <p>
                    Introduce el código del cliente.
                    Confirma el canje cuando entregues el producto
                    o prestes el servicio.
                </p>

                <?php if (is_array($resultado)): ?>
                    <?php if ($resultado['tipo'] === 'exito'): ?>
                        <?php $datos = $resultado['datos']; ?>

                        <div class="alert alert-success" role="status">
                            Cupón canjeado correctamente.
                        </div>

                        <dl class="canje-detalle">
                            <dt>Oferta</dt>
                            <dd>
                                <?= escaparCanje($datos['titulo']) ?>
                            </dd>

                            <dt>Código</dt>
                            <dd>
                                <?= escaparCanje($datos['codigo_unico']) ?>
                            </dd>

                            <dt>Estado</dt>
                            <dd>Canjeado</dd>

                            <dt>Fecha y hora de canje</dt>
                            <dd>
                                <?= escaparCanje($datos['fecha_canje']) ?>
                            </dd>
                        </dl>
                    <?php else: ?>
                        <div class="alert alert-error" role="alert">
                            <?= escaparCanje($resultado['mensaje']) ?>
                        </div>
                    <?php endif; ?>
                <?php endif; ?>

                <form method="post" action="canjear-cupon.php">
                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= escaparCanje($_SESSION['csrf_canje']) ?>"
                    >

                    <div class="form-group">
                        <label for="codigo">Código del cupón</label>
                        <input
                            id="codigo"
                            name="codigo"
                            type="text"
                            required
                            minlength="36"
                            maxlength="36"
                            pattern="[Cc][Uu][Pp]-[A-Fa-f0-9]{32}"
                            placeholder="CUP-..."
                            autocomplete="off"
                            autocapitalize="characters"
                            spellcheck="false"
                            aria-describedby="ayuda-codigo"
                        >
                        <p id="ayuda-codigo">
                            Copia el código completo que aparece
                            en la factura del cliente.
                        </p>
                    </div>

                    <button class="auth-button" type="submit">
                        Confirmar canje
                    </button>
                </form>
            </div>
        </section>
    </main>
</body>
</html>