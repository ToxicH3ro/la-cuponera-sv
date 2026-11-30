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
    exit($e->getMessage());
}

require_once dirname(__DIR__) . '/app/controllers/EmpresaController.php';

$ofertas = [];
$mensajeError = '';

try {
    require_once dirname(__DIR__) . '/app/config/database.php';
    $ofertas = (new EmpresaController($pdo))->listarMisOfertas();
} catch (DomainException $e) {
    http_response_code(403);
    $mensajeError = $e->getMessage();
} catch (Throwable $e) {
    http_response_code(500);
    error_log('[La Cuponera SV] Error al listar ofertas: ' . $e->getMessage());
    $mensajeError = 'No fue posible cargar tus ofertas.';
}

function escaparMisOfertas(string $valor): string
{
    return htmlspecialchars($valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function fechaMisOfertas(string $valor): string
{
    try {
        return (new DateTimeImmutable($valor))->format('d/m/Y H:i');
    } catch (Exception) {
        return 'Fecha no disponible';
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mis ofertas | La Cuponera SV</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <style>
        .mis-ofertas .dashboard-topbar {
            padding-inline: max(3%, (100% - 1250px) / 2);
            flex-wrap: wrap;
        }

        .mis-ofertas .dashboard-logout {
            text-decoration: none;
        }

        .mis-ofertas .company-table th {
            white-space: nowrap;
        }

        .mis-ofertas .company-table .precio {
            text-align: right;
            white-space: nowrap;
        }

        @media (max-width: 600px) {
            .mis-ofertas .dashboard-topbar {
                padding-inline: 4%;
            }
        }
    </style>
</head>
<body class="auth-body">
    <main class="company-list-container mis-ofertas">
        <header class="dashboard-topbar">
            <a class="dashboard-brand" href="dashboard.php">LA CUPONERA SV</a>
            <a class="dashboard-logout" href="dashboard.php">Volver al panel</a>
        </header>

        <section class="company-list-content">
            <div class="company-list-heading">
                <h1>Mis ofertas</h1>
            </div>

            <?php if ($mensajeError !== ''): ?>
                <div class="alert alert-error" role="alert">
                    <?= escaparMisOfertas($mensajeError) ?>
                </div>
            <?php elseif ($ofertas === []): ?>
                <div class="admin-empty">
                    <h2>Todavía no tienes ofertas registradas</h2>
                </div>
            <?php else: ?>
                <div class="company-table-wrapper" role="region" aria-label="Tabla de ofertas" tabindex="0">
                    <table class="company-table">
                        <thead>
                            <tr>
                                <th scope="col">Título</th>
                                <th scope="col" class="precio">Precio regular</th>
                                <th scope="col" class="precio">Precio de oferta</th>
                                <th scope="col">Vigencia</th>
                                <th scope="col">Fecha límite de canje</th>
                                <th scope="col">Cantidad máxima</th>
                                <th scope="col">Estado</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($ofertas as $oferta): ?>
                                <tr>
                                    <td><strong><?= escaparMisOfertas($oferta['titulo']) ?></strong></td>
                                    <td class="precio">$<?= number_format((float) $oferta['precio_regular'], 2) ?></td>
                                    <td class="precio">$<?= number_format((float) $oferta['precio_oferta'], 2) ?></td>
                                    <td>
                                        <small>Desde <?= fechaMisOfertas($oferta['fecha_inicio']) ?></small>
                                        <small>Hasta <?= fechaMisOfertas($oferta['fecha_fin']) ?></small>
                                    </td>
                                    <td><?= fechaMisOfertas($oferta['fecha_limite_canje']) ?></td>
                                    <td>
                                        <?= $oferta['cantidad_maxima'] === null
                                            ? 'Sin límite'
                                            : escaparMisOfertas((string) $oferta['cantidad_maxima']) ?>
                                    </td>
                                    <td><?= escaparMisOfertas(ucfirst($oferta['estado'])) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    </main>
</body>
</html>
