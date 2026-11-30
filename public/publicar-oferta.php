<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/app/helpers/auth.php';

iniciarSesion();

$usuario = obtenerUsuarioAutenticado();

if ($usuario === null) {
    header('Location: login.php');
    exit;
}

if ($usuario['rol'] !== 'empresa') {
    http_response_code(403);
    exit('Solo las empresas pueden publicar ofertas.');
}

require_once dirname(__DIR__) . '/app/config/database.php';
require_once dirname(__DIR__) . '/app/models/Empresa.php';
require_once dirname(__DIR__) . '/app/models/Oferta.php';

$empresa = (new Empresa($pdo))->buscarPorUsuarioId($usuario['id']);

if (($empresa['estado_aprobacion'] ?? null) !== 'aprobada') {
    http_response_code(403);
    exit('Tu empresa debe estar aprobada para publicar ofertas.');
}

$metodo = $_SERVER['REQUEST_METHOD'];

if (!in_array($metodo, ['GET', 'POST'], true)) {
    header('Allow: GET, POST');
    http_response_code(405);
    exit;
}

$_SESSION['csrf_publicar_oferta'] ??= bin2hex(random_bytes(32));

$campos = [
    'titulo' => '',
    'descripcion' => '',
    'precio_regular' => '',
    'precio_oferta' => '',
    'fecha_inicio' => '',
    'fecha_fin' => '',
    'fecha_limite_canje' => '',
    'cantidad_maxima' => '',
    'estado' => 'publicada',
];
$error = '';
$mensaje = $_SESSION['mensaje_publicar_oferta'] ?? '';
unset($_SESSION['mensaje_publicar_oferta']);

if ($metodo === 'POST') {
    $token = $_POST['csrf_token'] ?? '';

    if (!is_string($token) || !hash_equals($_SESSION['csrf_publicar_oferta'], $token)) {
        http_response_code(403);
        exit('El formulario ha caducado. Recarga la página e inténtalo nuevamente.');
    }

    try {
        foreach ($campos as $nombre => $valor) {
            $recibido = $_POST[$nombre] ?? '';

            if (!is_string($recibido)) {
                throw new InvalidArgumentException('Los datos enviados no son válidos.');
            }

            $campos[$nombre] = trim($recibido);
        }

        foreach (['precio_regular', 'precio_oferta'] as $nombre) {
            if (preg_match('/\A\d{1,8}(?:\.\d{1,2})?\z/', $campos[$nombre]) !== 1) {
                throw new InvalidArgumentException('Ingresa precios válidos con hasta dos decimales.');
            }
        }

        $cantidad = $campos['cantidad_maxima'] === '' ? null : filter_var(
            $campos['cantidad_maxima'],
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1, 'max_range' => 4294967295]]
        );

        if ($cantidad === false) {
            throw new InvalidArgumentException('Ingresa una cantidad válida o deja el campo vacío.');
        }

        $modelo = new Oferta($pdo);
        $modelo->crear(
            (int) $empresa['id'],
            $campos['titulo'],
            $campos['descripcion'],
            (float) $campos['precio_regular'],
            (float) $campos['precio_oferta'],
            str_replace('T', ' ', $campos['fecha_inicio']) . ':00',
            str_replace('T', ' ', $campos['fecha_fin']) . ':00',
            str_replace('T', ' ', $campos['fecha_limite_canje']) . ':00',
            $cantidad,
            $campos['estado']
        );

        $_SESSION['csrf_publicar_oferta'] = bin2hex(random_bytes(32));
        $_SESSION['mensaje_publicar_oferta'] = $campos['estado'] === 'publicada'
            ? 'La oferta se publicó. Aparecerá en el catálogo durante su vigencia.'
            : 'La oferta se guardó como no disponible.';

        header('Location: publicar-oferta.php', true, 303);
        exit;
    } catch (InvalidArgumentException | DomainException $e) {
        $error = $e->getMessage();
    } catch (Throwable $e) {
        error_log('[La Cuponera SV] Error al guardar oferta: ' . $e->getMessage());
        $error = 'No fue posible guardar la oferta. Inténtalo nuevamente.';
    }
}

function escaparOferta(string $valor): string
{
    return htmlspecialchars($valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$entradas = [
    'precio_regular' => ['Precio regular ($)', 'number', 'required min="0.01" max="99999999.99" step="0.01"'],
    'precio_oferta' => ['Precio de oferta ($)', 'number', 'required min="0.01" max="99999999.99" step="0.01"'],
    'fecha_inicio' => ['Fecha y hora de inicio', 'datetime-local', 'required'],
    'fecha_fin' => ['Fecha y hora de fin', 'datetime-local', 'required'],
    'fecha_limite_canje' => ['Fecha y hora límite de canje', 'datetime-local', 'required'],
    'cantidad_maxima' => ['Cantidad de cupones (opcional)', 'number', 'min="1" max="4294967295" step="1"'],
];
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Publicar oferta | La Cuponera SV</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <style>
        .publicar-oferta .dashboard-topbar {
            padding-inline: max(3%, (100% - 1250px) / 2);
            flex-wrap: wrap;
        }

        .publicar-oferta .dashboard-logout {
            text-decoration: none;
        }

        .publicar-oferta .auth-card {
            max-width: 840px;
            margin-inline: auto;
            padding: clamp(18px, 4vw, 38px);
        }

        .publicar-oferta .oferta-form {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 20px;
        }

        .publicar-oferta .form-group {
            margin-bottom: 0;
            min-width: 0;
        }

        .publicar-oferta .campo-ancho {
            grid-column: 1 / -1;
        }

        .publicar-oferta textarea {
            display: block;
            width: 100%;
            padding: 12px 14px;
            border: 1px solid var(--border);
            border-radius: 9px;
            color: var(--text);
            font: inherit;
            font-size: 14px;
            resize: vertical;
        }

        .publicar-oferta textarea:focus-visible {
            outline: 2px solid var(--primary-hover);
            outline-offset: 1px;
        }

        .publicar-oferta .ayuda-cantidad {
            margin: 6px 0 0;
            color: var(--muted);
            font-size: 14px;
        }

        @media (max-width: 600px) {
            .publicar-oferta .dashboard-topbar {
                padding-inline: 4%;
            }

            .publicar-oferta .oferta-form {
                grid-template-columns: minmax(0, 1fr);
            }
        }
    </style>
</head>
<body class="auth-body">
    <main class="company-list-container publicar-oferta">
        <header class="dashboard-topbar">
            <a class="dashboard-brand" href="dashboard.php">LA CUPONERA SV</a>
            <a class="dashboard-logout" href="dashboard.php">Volver al panel</a>
        </header>

        <div class="company-list-content">
            <section class="auth-card">
                <header class="company-list-heading">
                    <h1>Publicar oferta</h1>
                </header>

                <?php if ($error !== ''): ?>
                    <div class="alert alert-error" role="alert"><?= escaparOferta($error) ?></div>
                <?php endif; ?>

                <?php if ($mensaje !== ''): ?>
                    <div class="alert alert-success" role="status"><?= escaparOferta($mensaje) ?></div>
                <?php endif; ?>

                <form class="oferta-form" method="post" action="publicar-oferta.php">
                    <input type="hidden" name="csrf_token" value="<?= escaparOferta($_SESSION['csrf_publicar_oferta']) ?>">

                    <div class="form-group campo-ancho">
                        <label for="titulo">Título</label>
                        <input id="titulo" name="titulo" type="text"
                               value="<?= escaparOferta($campos['titulo']) ?>" required maxlength="180">
                    </div>

                    <div class="form-group campo-ancho">
                        <label for="descripcion">Descripción</label>
                        <textarea id="descripcion" name="descripcion" rows="4"
                                  required><?= escaparOferta($campos['descripcion']) ?></textarea>
                    </div>

                    <?php foreach ($entradas as $nombre => [$etiqueta, $tipo, $atributos]): ?>
                        <div class="form-group">
                            <label for="<?= $nombre ?>"><?= $etiqueta ?></label>
                            <input id="<?= $nombre ?>" name="<?= $nombre ?>" type="<?= $tipo ?>"
                                   value="<?= escaparOferta($campos[$nombre]) ?>" <?= $atributos ?>
                                   <?= $nombre === 'cantidad_maxima' ? 'aria-describedby="ayuda-cantidad"' : '' ?>>
                            <?php if ($nombre === 'cantidad_maxima'): ?>
                                <p class="ayuda-cantidad" id="ayuda-cantidad">
                                    Deja vacía la cantidad si la oferta no tiene límite de existencias.
                                </p>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>

                    <div class="form-group">
                        <label for="estado">Estado de la oferta</label>
                        <select id="estado" name="estado" required>
                            <option value="publicada" <?= $campos['estado'] === 'publicada' ? 'selected' : '' ?>>Disponible</option>
                            <option value="borrador" <?= $campos['estado'] === 'borrador' ? 'selected' : '' ?>>No disponible</option>
                        </select>
                    </div>

                    <button class="auth-button campo-ancho" type="submit">Guardar oferta</button>
                </form>
            </section>
        </div>
    </main>
</body>
</html>
