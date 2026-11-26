<?php
function liberar_reservas_vencidas($conexion)
{
    $conexion->begin_transaction();
    try {
        $consulta = $conexion->prepare(
            "SELECT id, id_producto, cantidad
             FROM reservas_carrito
             WHERE estado = 'activa' AND expira_en <= NOW()
             ORDER BY id
             FOR UPDATE"
        );
        if (!$consulta) {
            throw new RuntimeException('No se pudieron preparar las reservas vencidas.');
        }
        $consulta->execute();
        $resultado = $consulta->get_result();
        $reservas = [];
        while ($reserva = $resultado->fetch_assoc()) {
            $reservas[] = $reserva;
        }
        $consulta->close();

        foreach ($reservas as $reserva) {
            $marcar = $conexion->prepare(
                "UPDATE reservas_carrito
                 SET estado = 'liberada', actualizada_en = NOW()
                 WHERE id = ? AND estado = 'activa'"
            );
            if (!$marcar) {
                throw new RuntimeException('No se pudo liberar una reserva vencida.');
            }
            $idReserva = (int) $reserva['id'];
            $marcar->bind_param('i', $idReserva);
            $marcar->execute();
            $liberacionReal = $marcar->affected_rows === 1;
            $marcar->close();

            if ($liberacionReal) {
                $idProducto = (int) $reserva['id_producto'];
                $cantidad = (int) $reserva['cantidad'];
                $devolver = $conexion->prepare(
                    'UPDATE productos SET existencia = existencia + ? WHERE id = ?'
                );
                if (!$devolver) {
                    throw new RuntimeException('No se pudo devolver el inventario.');
                }
                $devolver->bind_param('ii', $cantidad, $idProducto);
                $devolver->execute();
                $devolver->close();

                $tipo = 'entrada';
                $motivo = 'Liberacion por reserva vencida #' . $idReserva;
                $movimiento = $conexion->prepare(
                    'INSERT INTO movimientos_inventario (id_producto, tipo, cantidad, fecha, motivo)
                     VALUES (?, ?, ?, NOW(), ?)'
                );
                if (!$movimiento) {
                    throw new RuntimeException('No se pudo registrar la liberacion.');
                }
                $movimiento->bind_param('isis', $idProducto, $tipo, $cantidad, $motivo);
                $movimiento->execute();
                $movimiento->close();
            }
        }
        $conexion->commit();
        return true;
    } catch (Throwable $error) {
        $conexion->rollback();
        error_log('No se pudieron liberar reservas vencidas: ' . $error->getMessage());
        return false;
    }
}

function cargar_reservas_cliente($conexion, $idUsuario)
{
    liberar_reservas_vencidas($conexion);
    $consulta = $conexion->prepare(
        "SELECT id_producto, cantidad
         FROM reservas_carrito
         WHERE id_usuario = ? AND estado = 'activa'"
    );
    if (!$consulta) {
        throw new RuntimeException('No se pudieron consultar las reservas del cliente.');
    }
    $consulta->bind_param('i', $idUsuario);
    $consulta->execute();
    $resultado = $consulta->get_result();
    $carrito = [];
    while ($fila = $resultado->fetch_assoc()) {
        $carrito[(int) $fila['id_producto']] = (int) $fila['cantidad'];
    }
    $consulta->close();
    $_SESSION['carrito'] = $carrito;
    return $carrito;
}

function reservar_unidades_cliente($conexion, $idUsuario, $idProducto, $cantidad)
{
    $conexion->begin_transaction();
    try {
        $producto = $conexion->prepare(
            'SELECT existencia FROM productos WHERE id = ? LIMIT 1 FOR UPDATE'
        );
        if (!$producto) {
            throw new RuntimeException('No se pudo preparar la reserva.');
        }
        $producto->bind_param('i', $idProducto);
        $producto->execute();
        $filaProducto = $producto->get_result()->fetch_assoc();
        $producto->close();
        if (!$filaProducto) {
            throw new DomainException('El producto ya no está disponible.');
        }

        $existencia = (int) $filaProducto['existencia'];
        if ($cantidad > $existencia) {
            throw new DomainException('La cantidad solicitada supera las existencias disponibles.');
        }

        $existente = $conexion->prepare(
            'SELECT id, cantidad, estado FROM reservas_carrito
             WHERE id_usuario = ? AND id_producto = ? LIMIT 1 FOR UPDATE'
        );
        if (!$existente) {
            throw new RuntimeException('No se pudo consultar la reserva.');
        }
        $existente->bind_param('ii', $idUsuario, $idProducto);
        $existente->execute();
        $filaReserva = $existente->get_result()->fetch_assoc();
        $existente->close();

        $nuevaCantidad = $cantidad;
        $idReserva = 0;
        if ($filaReserva) {
            $idReserva = (int) $filaReserva['id'];
            $nuevaCantidad = ($filaReserva['estado'] === 'activa'
                ? (int) $filaReserva['cantidad']
                : 0) + $cantidad;
        }

        $actualizarProducto = $conexion->prepare(
            'UPDATE productos SET existencia = existencia - ? WHERE id = ? AND existencia >= ?'
        );
        if (!$actualizarProducto) {
            throw new RuntimeException('No se pudo descontar la reserva.');
        }
        $actualizarProducto->bind_param('iii', $cantidad, $idProducto, $cantidad);
        $actualizarProducto->execute();
        if ($actualizarProducto->affected_rows !== 1) {
            $actualizarProducto->close();
            throw new DomainException('Las existencias cambiaron. Inténtalo nuevamente.');
        }
        $actualizarProducto->close();

        if ($idReserva > 0) {
            $actualizarReserva = $conexion->prepare(
                "UPDATE reservas_carrito
                 SET cantidad = ?, estado = 'activa', expira_en = DATE_ADD(NOW(), INTERVAL 15 DAY)
                 WHERE id = ? AND id_usuario = ?"
            );
            if (!$actualizarReserva) {
                throw new RuntimeException('No se pudo actualizar la reserva.');
            }
            $actualizarReserva->bind_param('iii', $nuevaCantidad, $idReserva, $idUsuario);
            $actualizarReserva->execute();
            $actualizarReserva->close();
        } else {
            $insertarReserva = $conexion->prepare(
                "INSERT INTO reservas_carrito (id_usuario, id_producto, cantidad, expira_en, estado)
                 VALUES (?, ?, ?, DATE_ADD(NOW(), INTERVAL 15 DAY), 'activa')"
            );
            if (!$insertarReserva) {
                throw new RuntimeException('No se pudo crear la reserva.');
            }
            $insertarReserva->bind_param('iii', $idUsuario, $idProducto, $nuevaCantidad);
            $insertarReserva->execute();
            $insertarReserva->close();
        }

        $conexion->commit();
        return $nuevaCantidad;
    } catch (Throwable $error) {
        $conexion->rollback();
        throw $error;
    }
}

function devolver_unidades_reserva($conexion, $idUsuario, $idProducto, $cantidad)
{
    $conexion->begin_transaction();
    try {
        $consulta = $conexion->prepare(
            "SELECT id, cantidad FROM reservas_carrito
             WHERE id_usuario = ? AND id_producto = ? AND estado = 'activa'
             LIMIT 1 FOR UPDATE"
        );
        if (!$consulta) {
            throw new RuntimeException('No se pudo consultar la reserva.');
        }
        $consulta->bind_param('ii', $idUsuario, $idProducto);
        $consulta->execute();
        $reserva = $consulta->get_result()->fetch_assoc();
        $consulta->close();
        if (!$reserva) {
            throw new DomainException('Ese producto ya no tiene una reserva activa.');
        }

        $idReserva = (int) $reserva['id'];
        $cantidadActual = (int) $reserva['cantidad'];
        if ($cantidad > $cantidadActual) {
            throw new DomainException('La cantidad a devolver no es válida.');
        }
        $cantidadNueva = $cantidadActual - $cantidad;

        $devolver = $conexion->prepare(
            'UPDATE productos SET existencia = existencia + ? WHERE id = ?'
        );
        if (!$devolver) {
            throw new RuntimeException('No se pudo devolver las unidades.');
        }
        $devolver->bind_param('ii', $cantidad, $idProducto);
        $devolver->execute();
        $devolver->close();

        if ($cantidadNueva === 0) {
            $estado = 'cancelada';
            $actualizar = $conexion->prepare(
                'UPDATE reservas_carrito SET estado = ?, actualizada_en = NOW() WHERE id = ?'
            );
            $actualizar->bind_param('si', $estado, $idReserva);
        } else {
            $actualizar = $conexion->prepare(
                'UPDATE reservas_carrito SET cantidad = ? WHERE id = ?'
            );
            $actualizar->bind_param('ii', $cantidadNueva, $idReserva);
        }
        if (!$actualizar) {
            throw new RuntimeException('No se pudo actualizar la reserva.');
        }
        $actualizar->execute();
        $actualizar->close();

        $tipo = 'entrada';
        $motivo = 'Unidades liberadas del carrito #' . $idReserva;
        $movimiento = $conexion->prepare(
            'INSERT INTO movimientos_inventario (id_producto, tipo, cantidad, fecha, motivo)
             VALUES (?, ?, ?, NOW(), ?)'
        );
        if (!$movimiento) {
            throw new RuntimeException('No se pudo registrar la devolucion.');
        }
        $movimiento->bind_param('isis', $idProducto, $tipo, $cantidad, $motivo);
        $movimiento->execute();
        $movimiento->close();

        $conexion->commit();
        return $cantidadNueva;
    } catch (Throwable $error) {
        $conexion->rollback();
        throw $error;
    }
}
