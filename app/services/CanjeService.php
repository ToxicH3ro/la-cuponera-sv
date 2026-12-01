<?php

declare(strict_types=1);

class CanjeService
{
    public function __construct(
        private PDO $pdo
    ) {
    }

    /**
     * Canjea un cupón de la empresa del usuario autenticado.
     *
     * El usuario debe obtenerse de la sesión, nunca del formulario.
     * Las fechas se comparan y registran con el reloj de MySQL.
     */
    public function canjear(
        int $usuarioEmpresaId,
        string $codigo
    ): array {
        $codigo = strtoupper(trim($codigo));

        if ($usuarioEmpresaId <= 0) {
            throw new InvalidArgumentException(
                'No fue posible identificar tu usuario.'
            );
        }

        if (preg_match('/\ACUP-[A-F0-9]{32}\z/', $codigo) !== 1) {
            throw new InvalidArgumentException(
                'Ingresa un código de cupón válido.'
            );
        }

        if ($this->pdo->inTransaction()) {
            throw new LogicException(
                'El canje debe iniciar su propia transacción.'
            );
        }

        $this->pdo->beginTransaction();

        try {
            // Comprobar el estado actual en la base de datos.
            $stmt = $this->pdo->prepare(
                "SELECT e.id
                 FROM empresas e
                 INNER JOIN usuarios u ON u.id = e.usuario_id
                 WHERE u.id = :usuario_id
                   AND u.rol = 'empresa'
                   AND u.estado = 'activo'
                   AND e.estado_aprobacion = 'aprobada'
                 LIMIT 1
                 FOR UPDATE"
            );

            $stmt->execute([
                'usuario_id' => $usuarioEmpresaId,
            ]);

            $empresaId = $stmt->fetchColumn();

            if ($empresaId === false) {
                throw new DomainException(
                    'Necesitas una cuenta empresarial activa y aprobada para canjear cupones.'
                );
            }

            // La propiedad se valida en la consulta.
            // No se revelan datos de cupones de otras empresas.
            // FOR UPDATE serializa los intentos sobre el mismo cupón.
            $stmt = $this->pdo->prepare(
                "SELECT
                    c.id,
                    c.codigo_unico,
                    c.estado,
                    c.fecha_canje,
                    o.titulo,
                    o.fecha_limite_canje,
                    co.estado AS estado_compra,
                    (o.fecha_limite_canje < NOW()) AS vencido
                 FROM cupones c
                 INNER JOIN ofertas o ON o.id = c.oferta_id
                 INNER JOIN compras co ON co.id = c.compra_id
                 WHERE c.codigo_unico = :codigo
                   AND o.empresa_id = :empresa_id
                 LIMIT 1
                 FOR UPDATE"
            );

            $stmt->execute([
                'codigo' => $codigo,
                'empresa_id' => (int) $empresaId,
            ]);

            $cupon = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($cupon === false) {
                throw new DomainException(
                    'El cupón no existe o no pertenece a tu empresa.'
                );
            }

            if ($cupon['estado'] === 'canjeado') {
                throw new DomainException(
                    'Este cupón ya fue canjeado.'
                );
            }

            if ($cupon['estado'] === 'cancelado') {
                throw new DomainException(
                    'Este cupón está cancelado.'
                );
            }

            if ($cupon['estado'] === 'vencido') {
                throw new DomainException(
                    'Este cupón está vencido.'
                );
            }

            if ($cupon['estado'] !== 'disponible') {
                throw new DomainException(
                    'El cupón no está disponible para canje.'
                );
            }

            if ($cupon['estado_compra'] !== 'completada') {
                throw new DomainException(
                    'La compra del cupón no está completada.'
                );
            }

            if ((int) $cupon['vencido'] === 1) {
                // Persistir el vencimiento detectado al intentar canjear.
                $stmt = $this->pdo->prepare(
                    "UPDATE cupones
                     SET estado = 'vencido'
                     WHERE id = :id
                       AND estado = 'disponible'"
                );

                $stmt->execute([
                    'id' => (int) $cupon['id'],
                ]);

                $this->pdo->commit();

                throw new DomainException(
                    'La fecha límite de canje terminó. El cupón está vencido.'
                );
            }

            // Revalidar estado, propiedad, compra y plazo al actualizar.
            $stmt = $this->pdo->prepare(
                "UPDATE cupones c
                 INNER JOIN ofertas o ON o.id = c.oferta_id
                 INNER JOIN compras co ON co.id = c.compra_id
                 SET c.estado = 'canjeado',
                     c.fecha_canje = NOW()
                 WHERE c.id = :id
                   AND o.empresa_id = :empresa_id
                   AND c.estado = 'disponible'
                   AND co.estado = 'completada'
                   AND o.fecha_limite_canje >= NOW()"
            );

            $stmt->execute([
                'id' => (int) $cupon['id'],
                'empresa_id' => (int) $empresaId,
            ]);

            if ($stmt->rowCount() !== 1) {
                throw new DomainException(
                    'No se pudo canjear el cupón. Su estado o plazo de canje cambió.'
                );
            }

            $stmt = $this->pdo->prepare(
                'SELECT fecha_canje
                 FROM cupones
                 WHERE id = :id'
            );

            $stmt->execute([
                'id' => (int) $cupon['id'],
            ]);

            $fechaCanje = (string) $stmt->fetchColumn();

            $this->pdo->commit();

            return [
                'codigo_unico' => $cupon['codigo_unico'],
                'titulo' => $cupon['titulo'],
                'estado' => 'canjeado',
                'fecha_canje' => $fechaCanje,
            ];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $e;
        }
    }
}