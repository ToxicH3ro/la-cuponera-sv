<?php

declare(strict_types=1);

class Reporte
{
    public function __construct(
        private PDO $pdo
    ) {
    }

    /**
     * Obtiene el reporte de ventas y actividad por empresa.
     *
     * Las fechas filtran las ventas según compras.fecha.
     * El conteo de ofertas representa el estado actual de las ofertas.
     */
    public function obtenerReporteEmpresas(
        ?string $fechaInicio = null,
        ?string $fechaFin = null,
        string $busqueda = ''
    ): array {
        $fechaInicio = $this->validarFecha($fechaInicio);
        $fechaFin = $this->validarFecha($fechaFin);

        if (
            $fechaInicio !== null
            && $fechaFin !== null
            && $fechaInicio > $fechaFin
        ) {
            throw new InvalidArgumentException(
                'La fecha inicial no puede ser posterior a la fecha final.'
            );
        }

        $busqueda = trim($busqueda);

        if (strlen($busqueda) > 150) {
            throw new InvalidArgumentException(
                'La búsqueda no puede superar los 150 caracteres.'
            );
        }

        $sql = '
            SELECT
                e.id AS empresa_id,
                e.nombre AS nombre_empresa,
                e.nit,
                e.estado_aprobacion,
                e.comision_porcentaje,

                COALESCE(ofertas.total_ofertas, 0)
                    AS total_ofertas,

                COALESCE(ofertas.ofertas_publicadas, 0)
                    AS ofertas_publicadas,

                COALESCE(ventas.cupones_vendidos, 0)
                    AS cupones_vendidos,

                COALESCE(ventas.ventas_brutas, 0.00)
                    AS ventas_brutas,

                COALESCE(ventas.comision_total, 0.00)
                    AS comision_total,

                COALESCE(ventas.ingreso_empresa, 0.00)
                    AS ingreso_empresa

            FROM empresas e

            LEFT JOIN (
                SELECT
                    empresa_id,
                    COUNT(*) AS total_ofertas,

                    SUM(
                        CASE
                            WHEN estado = :estado_publicada
                            THEN 1
                            ELSE 0
                        END
                    ) AS ofertas_publicadas

                FROM ofertas
                GROUP BY empresa_id
            ) ofertas
                ON ofertas.empresa_id = e.id

            LEFT JOIN (
                SELECT
                    o.empresa_id,

                    COUNT(c.id) AS cupones_vendidos,

                    ROUND(
                        SUM(c.precio_pagado),
                        2
                    ) AS ventas_brutas,

                    ROUND(
                        SUM(
                            ROUND(
                                c.precio_pagado
                                * c.comision_aplicada / 100,
                                2
                            )
                        ),
                        2
                    ) AS comision_total,

                    ROUND(
                        SUM(
                            c.precio_pagado
                            - ROUND(
                                c.precio_pagado
                                * c.comision_aplicada / 100,
                                2
                            )
                        ),
                        2
                    ) AS ingreso_empresa

                FROM cupones c

                INNER JOIN compras co
                    ON co.id = c.compra_id

                INNER JOIN ofertas o
                    ON o.id = c.oferta_id

                WHERE co.estado = :estado_completada
                  AND c.estado <> :estado_cupon_cancelado
        ';

        $parametros = [
            'estado_publicada' => 'publicada',
            'estado_completada' => 'completada',
            'estado_cupon_cancelado' => 'cancelado',
        ];

        if ($fechaInicio !== null) {
            $sql .= '
                AND co.fecha >= :fecha_inicio
            ';

            $parametros['fecha_inicio'] = $fechaInicio . ' 00:00:00';
        }

        if ($fechaFin !== null) {
            $sql .= '
                AND co.fecha < DATE_ADD(
                    :fecha_fin,
                    INTERVAL 1 DAY
                )
            ';

            $parametros['fecha_fin'] = $fechaFin . ' 00:00:00';
        }

        $sql .= '
                GROUP BY o.empresa_id
            ) ventas
                ON ventas.empresa_id = e.id

            WHERE 1 = 1
        ';

        if ($busqueda !== '') {
            $sql .= '
                AND (
                    e.nombre LIKE :nombre_empresa
                    OR e.nit LIKE :nit_empresa
                )
            ';

            $termino = '%' . $busqueda . '%';

            $parametros['nombre_empresa'] = $termino;
            $parametros['nit_empresa'] = $termino;
        }

        $sql .= '
            ORDER BY e.nombre ASC, e.id ASC
        ';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($parametros);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Valida una fecha con formato AAAA-MM-DD.
     *
     * Permite null para indicar que no se aplicará ese límite.
     */
    private function validarFecha(?string $fecha): ?string
    {
        if ($fecha === null || $fecha === '') {
            return null;
        }

        $fechaObjeto = DateTimeImmutable::createFromFormat(
            '!Y-m-d',
            $fecha
        );

        $errores = DateTimeImmutable::getLastErrors();

        if (
            $fechaObjeto === false
            || (
                $errores !== false
                && (
                    $errores['warning_count'] > 0
                    || $errores['error_count'] > 0
                )
            )
            || $fechaObjeto->format('Y-m-d') !== $fecha
        ) {
            throw new InvalidArgumentException(
                'Las fechas deben tener un formato válido AAAA-MM-DD.'
            );
        }

        return $fecha;
    }

    /**
     * Obtiene el reporte de cuentas administrativas y su actividad.
     * Las fechas de registro filtran las cuentas de administradores.
     * Las fechas de actividad filtran las acciones de la bitácora.
     */
    public function obtenerReporteAdministradores(
        ?string $fechaInicio = null,
        ?string $fechaFin = null,
        string $busqueda = '',
        ?string $actividadDesde = null,
        ?string $actividadHasta = null
    ): array {
        // Validar fechas de registro.
        $fechaInicio = $this->validarFecha($fechaInicio);
        $fechaFin = $this->validarFecha($fechaFin);

        if (
            $fechaInicio !== null
            && $fechaFin !== null
            && $fechaInicio > $fechaFin
        ) {
            throw new InvalidArgumentException(
                'La fecha inicial de registro no puede ser posterior a la final.'
            );
        }

        // Validar fechas de actividad.
        $actividadDesde = $this->validarFecha($actividadDesde);
        $actividadHasta = $this->validarFecha($actividadHasta);

        if (
            $actividadDesde !== null
            && $actividadHasta !== null
            && $actividadDesde > $actividadHasta
        ) {
            throw new InvalidArgumentException(
                'La fecha inicial de actividad no puede ser posterior a la final.'
            );
        }

        $busqueda = trim($busqueda);

        if (strlen($busqueda) > 150) {
            throw new InvalidArgumentException(
                'La búsqueda no puede superar los 150 caracteres.'
            );
        }

        $sql = '
            SELECT
                u.id,
                u.usuario,
                u.correo,
                u.estado,
                u.creado_en,
                u.actualizado_en,

                COALESCE(actividad.total_acciones, 0)
                    AS total_acciones,

                actividad.ultima_actividad,

                COALESCE(
                    actividad.tipos_acciones,
                    :sin_actividad
                ) AS tipos_acciones,

                COALESCE(actividad.empresas_aprobadas, 0)
                    AS empresas_aprobadas,

                COALESCE(actividad.empresas_rechazadas, 0)
                    AS empresas_rechazadas,

                COALESCE(actividad.administradores_registrados, 0)
                    AS administradores_registrados

            FROM usuarios u

            LEFT JOIN (
                SELECT
                    administrador_id,

                    COUNT(*) AS total_acciones,

                    MAX(creado_en) AS ultima_actividad,

                    GROUP_CONCAT(
                        DISTINCT accion
                        ORDER BY accion ASC
                    ) AS tipos_acciones,

                    SUM(
                        CASE
                            WHEN accion = :accion_aprobada
                            THEN 1
                            ELSE 0
                        END
                    ) AS empresas_aprobadas,

                    SUM(
                        CASE
                            WHEN accion = :accion_rechazada
                            THEN 1
                            ELSE 0
                        END
                    ) AS empresas_rechazadas,

                    SUM(
                        CASE
                            WHEN accion = :accion_admin
                            THEN 1
                            ELSE 0
                        END
                    ) AS administradores_registrados

                FROM bitacora_administrativa

                WHERE 1 = 1
        ';

        $parametros = [
            'sin_actividad' => 'Sin actividad registrada',
            'accion_aprobada' => 'EMPRESA_APROBADA',
            'accion_rechazada' => 'EMPRESA_RECHAZADA',
            'accion_admin' => 'ADMINISTRADOR_REGISTRADO',
        ];

        // Filtros de actividad.
        if ($actividadDesde !== null) {
            $sql .= '
                AND creado_en >= :actividad_desde
            ';

            $parametros['actividad_desde'] =
                $actividadDesde . ' 00:00:00';
        }

        if ($actividadHasta !== null) {
            $sql .= '
                AND creado_en < DATE_ADD(
                    :actividad_hasta,
                    INTERVAL 1 DAY
                )
            ';

            $parametros['actividad_hasta'] =
                $actividadHasta . ' 00:00:00';
        }

        $sql .= '
                GROUP BY administrador_id

            ) actividad
                ON actividad.administrador_id = u.id

            WHERE u.rol = :rol
        ';

        $parametros['rol'] = 'admin';

        // Filtros de fecha de registro de la cuenta.
        if ($fechaInicio !== null) {
            $sql .= '
                AND u.creado_en >= :fecha_inicio
            ';

            $parametros['fecha_inicio'] =
                $fechaInicio . ' 00:00:00';
        }

        if ($fechaFin !== null) {
            $sql .= '
                AND u.creado_en < DATE_ADD(
                    :fecha_fin,
                    INTERVAL 1 DAY
                )
            ';

            $parametros['fecha_fin'] =
                $fechaFin . ' 00:00:00';
        }

        // Búsqueda por usuario o correo.
        if ($busqueda !== '') {
            $sql .= '
                AND (
                    u.usuario LIKE :usuario
                    OR u.correo LIKE :correo
                )
            ';

            $termino = '%' . $busqueda . '%';

            $parametros['usuario'] = $termino;
            $parametros['correo'] = $termino;
        }

        $sql .= '
            ORDER BY u.creado_en DESC, u.id DESC
        ';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($parametros);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}