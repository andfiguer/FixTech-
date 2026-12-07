<?php
declare(strict_types=1);

require __DIR__ . '/conexion.php';

date_default_timezone_set('America/Guayaquil');
session_start();
// token de la sesion, cada form lo lleva escondido para q no lo manden desde otro lado
$_SESSION['token'] ??= bin2hex(random_bytes(32));
$mensaje = $_SESSION['mensaje'] ?? '';
unset($_SESSION['mensaje']);
// Comentarios hechos por nuestra auditoria personal (Andy y Jeremy). Para nuestro proyecto de XAMMP - PHP 

// Variables que usa el HTML..
$error = '';
$entrada = [];
$tecnicos = [];
$tecnicoActual = null;
$activas = [];
$historial = [];
$repuestos = [];
$estadosActivos = ['Asignada', 'Sin Stock', 'Cotizada', 'En Reparación'];
$estadosCotizables = ['Asignada', 'Sin Stock', 'Cotizada'];



// Texto especial a un texto aceptado para HTML
function escapar(string $texto): string
{
    return htmlspecialchars($texto, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}


// Muestra cualquier valor de la BD. Si viene NULL muestra vacío.
function mostrar(mixed $valor): string
{
    return $valor === null ? '' : escapar((string) $valor);
}

// Muestra guines en campso vacios.
function Guion(mixed $valor): string
{
    $texto = $valor === null ? '' : trim((string) $valor);
    return $texto === '' ? '-' : escapar($texto);
}

// Una reparacion tiene cotización si no está en Solicitada, Asignada o Cancelada.
function estaCotizada(array $fila): bool
{
    return !in_array($fila['estado'], ['Solicitada', 'Asignada', 'Cancelada'], true);
}

// Cotización real es cuando ya se ha cotizado y tiene costo. en el caso de 'No hay repuesto' el costo es 0 hasta cotizar nuevamente.
function tieneCotizacion(array $fila): bool
{
    return estaCotizada($fila) && (float) $fila['costo_reparacion'] > 0;
}

// Muestra un valor como dinero: $0.00
function dinero(mixed $valor): string
{
    return '$' . number_format((float) $valor, 2, '.', '');
}


// Lee un id (entero mayor o igual a 1) del formulario.
function leerId(array $datos, string $campo): int
{
    $id = filter_var($datos[$campo] ?? '', FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1],
    ]);
    if ($id === false) {
        throw new InvalidArgumentException('Selecciona un valor válido en ' . $campo . '.');
    }
    return $id;
}


// Lee la fecha de llegada del repuesto (AAAA-MM-DD). No puede ser anterior a hoy.
function leerFechaLlegada(array $datos): string
{
    $texto = $datos['fecha_llegada'] ?? '';
    $texto = is_string($texto) ? trim($texto) : '';
    $fecha = DateTime::createFromFormat('!Y-m-d', $texto);
    if (!$fecha || $fecha->format('Y-m-d') !== $texto) {
        throw new InvalidArgumentException('Indica la fecha de llegada del repuesto.');
    }
    if ($texto < date('Y-m-d')) {
        throw new InvalidArgumentException('La fecha de llegada no puede ser anterior a hoy.');
    }
    if ($fecha->format('N') !== '1') {
        throw new InvalidArgumentException('Los repuestos solo llegan los lunes: elige una fecha que sea lunes.');
    }
    return $texto;
}


// Busca la reparación y comprueba que sea del técnico que envía el formulario.
function buscarReparacion(PDO $pdo, int $idReparacion, int $idTecnico): array
{
    $consulta = $pdo->prepare('SELECT * FROM reparaciones WHERE id_reparacion = ? AND id_tecnico = ?');
    $consulta->execute([$idReparacion, $idTecnico]);
    $reparacion = $consulta->fetch();
    if (!$reparacion) {
        throw new InvalidArgumentException('La reparación no existe o no está asignada a este técnico.');
    }
    return $reparacion;
}



try {
    $pdo = conectar();

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $entrada = $_POST;

        try {
            $token = $entrada['token'] ?? null;
            // si el token no es igual al de la sesion no deja seguir
            if (!is_string($token) || !hash_equals($_SESSION['token'], $token)) {
                throw new InvalidArgumentException('Recarga la página y vuelve a enviar el formulario.');
            }

            // Todas las acciones necesitan el técnico y la reparación.
            $idTecnico = leerId($entrada, 'id_tecnico');
            $idReparacion = leerId($entrada, 'id_reparacion');
            $reparacion = buscarReparacion($pdo, $idReparacion, $idTecnico);

            switch ($entrada['accion'] ?? '') {
                case 'cotizar':
                    // El técnico revisa el equipo y registra el repuesto, la mano de obra y los días.
                    if (!in_array($reparacion['estado'], $estadosCotizables, true)) {
                        throw new InvalidArgumentException('Solo se cotiza una reparación asignada, sin stock o ya cotizada.');
                    }

                    // C) No hay el repuesto en inventario: no hay mano de obra ni días, solo fecha de llegada y nota.
                    if (($entrada['id_repuesto'] ?? '') === 'sin_repuesto') {
                        $nota = $entrada['nota_tecnica'] ?? '';
                        $nota = is_string($nota) ? trim($nota) : '';
                        if ($nota === '' || mb_strlen($nota) > 500) {
                            throw new InvalidArgumentException('Escribe en la nota técnica qué repuesto hace falta (hasta 500 caracteres).');
                        }
                        $fechaLlegada = leerFechaLlegada($entrada);

                        $pdo->beginTransaction();
                        $borrar = $pdo->prepare('DELETE FROM detalle_reparacion_repuestos WHERE id_reparacion = ?');
                        $borrar->execute([$idReparacion]);
                        $actualizar = $pdo->prepare(
                            "UPDATE reparaciones SET costo_reparacion = 0, nota_tecnica = ?, duracion_dias = 1, aplica_oferta_telefono = 0, "
                            . "id_telefono_ofrecido = NULL, decision_cliente = 'Reparar', estado = 'Sin Stock', fecha_llegada_repuesto = ? WHERE id_reparacion = ?"
                        );
                        $actualizar->execute([$nota, $fechaLlegada, $idReparacion]);
                        $pdo->commit();

                        $_SESSION['mensaje'] = 'Reparación en espera: el repuesto llega el ' . $fechaLlegada . '. Cuando llegue y se registre en inventario, vuelve a cotizarla.';
                        break;
                    }

                    $idRepuesto = leerId($entrada, 'id_repuesto');

                    $manoObra = filter_var($entrada['mano_obra'] ?? '', FILTER_VALIDATE_FLOAT);
                    if ($manoObra === false || $manoObra < 0 || $manoObra > 99999) {
                        throw new InvalidArgumentException('La mano de obra debe ser un valor desde 0.');
                    }

                    $dias = filter_var($entrada['duracion_dias'] ?? '', FILTER_VALIDATE_INT, [
                        'options' => ['min_range' => 1, 'max_range' => 60],
                    ]);
                    if ($dias === false) {
                        throw new InvalidArgumentException('Los días estimados deben estar entre 1 y 60.');
                    }

                    $nota = $entrada['nota_tecnica'] ?? '';
                    $nota = is_string($nota) ? trim($nota) : '';
                    if (mb_strlen($nota) > 500) {
                        throw new InvalidArgumentException('La nota técnica admite hasta 500 caracteres.');
                    }

                    // Datos del repuesto elegido
                    $consulta = $pdo->prepare("SELECT nombre, precio, stock FROM productos WHERE id_producto = ? AND categoria = 'Repuesto'");
                    $consulta->execute([$idRepuesto]);
                    $repuesto = $consulta->fetch();
                    if (!$repuesto) {
                        throw new InvalidArgumentException('El repuesto elegido no existe.');
                    }
                    // El repuesto debe ser de la marca y el modelo del equipo.
                    $consulta = $pdo->prepare('SELECT marca, modelo FROM productos WHERE id_producto = ?');
                    $consulta->execute([$idRepuesto]);
                    $datosRepuesto = $consulta->fetch();
                    if (mb_strtolower(trim($datosRepuesto['marca'])) !== mb_strtolower(trim($reparacion['marca_telefono']))
                        || mb_strtolower(trim($datosRepuesto['modelo'])) !== mb_strtolower(trim($reparacion['modelo_telefono_cliente']))) {
                        throw new InvalidArgumentException('Ese repuesto no es de la marca y modelo del equipo. Si no hay repuesto, elige "No hay repuesto".');
                    }

                    // costo total = precio del repuesto + mano de obra
                    $costo = round((float) $repuesto['precio'] + $manoObra, 2);

                    // Teléfono nuevo del mismo modelo (tabla referencial = productos de categoría Teléfono)
                    $consulta = $pdo->prepare("SELECT id_producto, nombre, precio FROM productos WHERE categoria = 'Telefono' AND modelo = ? AND stock > 0 ORDER BY precio LIMIT 1");
                    $consulta->execute([$reparacion['modelo_telefono_cliente']]);
                    $telefono = $consulta->fetch();

                    $estado = 'Cotizada';
                    $decision = 'Reparar';
                    $aplicaOferta = 0;
                    $idTelefonoOfrecido = null;
                    $fechaLlegada = null;

                    // B) El repuesto existe pero no tiene stock: la fecha de llegada es obligatoria.
                    // A) Con stock no se pide fecha de llegada.
                    if ((int) $repuesto['stock'] < 1) {
                        $fechaLlegada = leerFechaLlegada($entrada);
                    }

                    // regla del 50, si el costo pasa la mitad del cel nuevo se le ofrece el cambio al cliente
                    if ($telefono && $costo > (float) $telefono['precio'] * 0.5) {
                        // Validación del 50%: conviene ofrecer un teléfono nuevo.
                        $aplicaOferta = 1;
                        $idTelefonoOfrecido = (int) $telefono['id_producto'];
                        $decision = 'Pendiente';
                        $_SESSION['mensaje'] = 'La reparación cuesta ' . dinero($costo) . ' y supera el 50% de un '
                            . $telefono['nombre'] . ' nuevo (' . dinero($telefono['precio']) . '). '
                            . 'Se le ofrecerá al cliente el teléfono nuevo.';
                    } elseif ($fechaLlegada !== null) {
                        // No hay repuesto en stock: queda en espera hasta la fecha de llegada.
                        $estado = 'Sin Stock';
                        $_SESSION['mensaje'] = 'No hay stock de ' . $repuesto['nombre'] . '. La reparación queda en espera hasta el ' . $fechaLlegada . '.';
                    } else {
                        $_SESSION['mensaje'] = 'Cotización guardada: ' . dinero($costo) . ' en ' . $dias . ' día(s).';
                    }

                    // Guardo el repuesto y la cotización juntos.
                    $pdo->beginTransaction();

                    $borrar = $pdo->prepare('DELETE FROM detalle_reparacion_repuestos WHERE id_reparacion = ?');
                    $borrar->execute([$idReparacion]);

                    $detalle = $pdo->prepare('INSERT INTO detalle_reparacion_repuestos (id_reparacion, id_producto, cantidad, precio_unitario) VALUES (?, ?, 1, ?)');
                    $detalle->execute([$idReparacion, $idRepuesto, $repuesto['precio']]);

                    $actualizar = $pdo->prepare(
                        'UPDATE reparaciones SET costo_reparacion = ?, nota_tecnica = ?, duracion_dias = ?, aplica_oferta_telefono = ?, '
                        . 'id_telefono_ofrecido = ?, decision_cliente = ?, estado = ?, fecha_llegada_repuesto = ? WHERE id_reparacion = ?'
                    );
                    $actualizar->execute([$costo, $nota === '' ? null : $nota, $dias, $aplicaOferta, $idTelefonoOfrecido, $decision, $estado, $fechaLlegada, $idReparacion]);

                    $pdo->commit();
                    break;


                case 'iniciar':
                    // Empieza la reparación solo si el cliente aceptó reparar y hay repuesto.
                    if (!in_array($reparacion['estado'], ['Cotizada', 'Sin Stock'], true)) {
                        throw new InvalidArgumentException('Solo se inicia una reparación cotizada o que estaba sin stock.');
                    }
                    if ($reparacion['decision_cliente'] !== 'Reparar') {
                        throw new InvalidArgumentException('El cliente todavía no decide entre reparar o aceptar el teléfono nuevo.');
                    }

                    $consulta = $pdo->prepare('SELECT COUNT(*) FROM detalle_reparacion_repuestos WHERE id_reparacion = ?');
                    $consulta->execute([$idReparacion]);
                    if ((int) $consulta->fetchColumn() === 0) {
                        throw new InvalidArgumentException('Primero registra la cotización con el repuesto.');
                    }

                    // Revisa si algún repuesto no alcanza. Al stock se le restan los repuestos que ya usan
                    // otras reparaciones que están En Reparación (todavía no se dieron de baja).
                    $consulta = $pdo->prepare(
                        'SELECT p.nombre FROM detalle_reparacion_repuestos d JOIN productos p ON p.id_producto = d.id_producto '
                        . 'WHERE d.id_reparacion = ? AND (p.stock - COALESCE((SELECT SUM(d2.cantidad) FROM detalle_reparacion_repuestos d2 '
                        . "JOIN reparaciones r2 ON r2.id_reparacion = d2.id_reparacion WHERE d2.id_producto = d.id_producto "
                        . "AND r2.estado = 'En Reparación' AND r2.id_reparacion <> d.id_reparacion), 0)) < d.cantidad"
                    );
                    $consulta->execute([$idReparacion]);
                    $faltante = $consulta->fetchColumn();

                    if ($faltante !== false) {
                        $cambiar = $pdo->prepare("UPDATE reparaciones SET estado = 'Sin Stock' WHERE id_reparacion = ?");
                        $cambiar->execute([$idReparacion]);
                        $_SESSION['mensaje'] = 'No hay stock disponible de ' . $faltante . ' (puede estar reservado por otra reparación en curso). La reparación pasa a Sin Stock hasta que llegue el repuesto.';
                        break;
                    }

                    $cambiar = $pdo->prepare("UPDATE reparaciones SET estado = 'En Reparación', fecha_inicio_real = CURDATE() WHERE id_reparacion = ?");
                    $cambiar->execute([$idReparacion]);
                    $_SESSION['mensaje'] = 'La reparación #' . $idReparacion . ' está en reparación.';
                    break;


                case 'terminar':
                    // Al terminar se da de baja el repuesto del inventario.
                    if ($reparacion['estado'] !== 'En Reparación') {
                        throw new InvalidArgumentException('Solo se termina una reparación que está en reparación.');
                    }

                    $pdo->beginTransaction();

                    $consulta = $pdo->prepare(
                        'SELECT d.id_producto, d.cantidad, p.nombre FROM detalle_reparacion_repuestos d '
                        . 'JOIN productos p ON p.id_producto = d.id_producto WHERE d.id_reparacion = ?'
                    );
                    $consulta->execute([$idReparacion]);
                    $usados = $consulta->fetchAll();

                    // el AND stock >= ? es para q el stock nunca quede en negativo
                    $descontar = $pdo->prepare('UPDATE productos SET stock = stock - ? WHERE id_producto = ? AND stock >= ?');
                    $movimiento = $pdo->prepare(
                        "INSERT INTO movimientos_inventario (id_producto, tipo_movimiento, cantidad, fecha_movimiento, observacion) "
                        . "VALUES (?, 'Reparación', ?, CURDATE(), ?)"
                    );

                    foreach ($usados as $usado) {
                        $descontar->execute([$usado['cantidad'], $usado['id_producto'], $usado['cantidad']]);
                        if ($descontar->rowCount() !== 1) {
                            throw new InvalidArgumentException('No hay stock suficiente de ' . $usado['nombre'] . ' para terminar la reparación.');
                        }
                        $movimiento->execute([$usado['id_producto'], $usado['cantidad'], 'Reparación #' . $idReparacion]);
                    }

                    $cambiar = $pdo->prepare("UPDATE reparaciones SET estado = 'Reparado', fecha_fin_reparacion = CURDATE() WHERE id_reparacion = ?");
                    $cambiar->execute([$idReparacion]);

                    $pdo->commit();
                    $_SESSION['mensaje'] = 'Reparación #' . $idReparacion . ' terminada. El repuesto se dio de baja del inventario.';
                    break;


                default:
                    throw new InvalidArgumentException('Acción no válida.');
            }

            // redirijo con 303 asi si recargan la pagina no se manda otra vez el form
            header('Location: tecnico.php?tecnico=' . $idTecnico, true, 303);
            exit;

        } catch (InvalidArgumentException $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack(); // Deshace lo que se alcanzó a guardar
            }
            http_response_code(422);
            $error = $exception->getMessage();
            $_GET['tecnico'] = $entrada['id_tecnico'] ?? ''; // Mantener el técnico elegido
        }
    }

    // Técnicos activos para el selector
    $tecnicos = $pdo->query(
        'SELECT id_tecnico, nombre, apellido, especialidad FROM tecnicos WHERE activo = 1 ORDER BY nombre, apellido'
    )->fetchAll();

    $idElegido = filter_var($_GET['tecnico'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    // busco cual tecnico se escogio en el select
    foreach ($tecnicos as $tecnico) {
        if ((int) $tecnico['id_tecnico'] === $idElegido) {
            $tecnicoActual = $tecnico;
        }
    }

    if ($tecnicoActual !== null) {
        // Reparaciones del técnico con sus fechas y la entrega estimada
        $consulta = $pdo->prepare(
            "SELECT r.id_reparacion, CONCAT(c.nombre, ' ', c.apellido) AS cliente, c.telefono, "
            . 'r.marca_telefono, r.modelo_telefono_cliente, r.color_telefono, r.accesorios_incluidos, r.falla_reportada, '
            . 'r.nota_tecnica, CASE WHEN r.estado = \'Teléfono Aceptado\' AND r.fecha_entrega IS NOT NULL THEN COALESCE((SELECT pt.precio FROM productos pt WHERE pt.id_producto = r.id_telefono_ofrecido), r.costo_reparacion) ELSE r.costo_reparacion END AS costo_reparacion, r.aplica_oferta_telefono, r.decision_cliente, r.estado, '
            . 'r.fecha_ingreso, r.fecha_llegada_repuesto, r.duracion_dias, r.fecha_inicio_real, r.fecha_fin_reparacion, r.fecha_entrega, '
            . 'DATE_ADD(COALESCE(r.fecha_inicio_real, r.fecha_llegada_repuesto, r.fecha_ingreso), INTERVAL r.duracion_dias DAY) AS entrega_estimada, '
            . "(SELECT GROUP_CONCAT(p.nombre SEPARATOR ', ') FROM detalle_reparacion_repuestos d "
            . 'JOIN productos p ON p.id_producto = d.id_producto WHERE d.id_reparacion = r.id_reparacion) AS repuestos '
            . 'FROM reparaciones r JOIN clientes c ON c.id_cliente = r.id_cliente '
            . 'WHERE r.id_tecnico = ? ORDER BY r.fecha_ingreso, r.id_reparacion'
        );
        $consulta->execute([$idElegido]);

        // Separo las activas del historial
        foreach ($consulta->fetchAll() as $fila) {
            if (in_array($fila['estado'], $estadosActivos, true)) {
                $activas[] = $fila;
            } else {
                $historial[] = $fila;
            }
        }

        // todos los repuestos para el select de cotizar y la tabla de abajo
        $repuestos = $pdo->query(
            "SELECT id_producto, nombre, marca, modelo, stock, precio, ubicacion_fisica FROM productos WHERE categoria = 'Repuesto' ORDER BY modelo, nombre"
        )->fetchAll();
    }

} catch (PDOException $exception) {
    // Guardamos el error en log y aquí muestro el mensaje de error
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    http_response_code(500);
    error_log($exception->getMessage());
    $error = 'Falla en la consulta a la base de datos.';
}

// [Aquí cuento las reparaciones para el resumen]
$totalSinStock = 0;
$totalEnReparacion = 0;
foreach ($activas as $fila) {
    if ($fila['estado'] === 'Sin Stock') {
        $totalSinStock++;
    }
    if ($fila['estado'] === 'En Reparación') {
        $totalEnReparacion++;
    }
}
?>

<!DOCTYPE html>
<html lang="es">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>FIXTECH - Panel del Técnico</title>
        <link rel="stylesheet" href="../css/estilos.css">
    </head>
    <body>
        <header>
            <h1>Panel del Técnico</h1>
            <nav>
                <a href="../index.php">Administrador</a>
                <a href="tecnico.php">Técnico</a>
                <a href="cliente.php">Cliente</a>
            </nav>
        </header>

        <main>
            <!-- Pop up de mensajes: -->
            <?php if ($error !== '' || $mensaje !== ''): ?>
                <dialog id="popup" open>
                    <h3><?= $error !== '' ? 'Atención' : 'Aviso' ?></h3>
                    <p role="<?= $error !== '' ? 'alert' : 'status' ?>"><?= escapar($error !== '' ? $error : $mensaje) ?></p>
                    <form method="dialog">
                        <button type="submit">Cerrar</button>
                    </form>
                </dialog>
            <?php endif; ?>


            <section>
                <!-- aqui el tecnico escoje su nombre y ve solo lo suyo -->
                <h2>Seleccionar técnico</h2>
                <form action="tecnico.php" method="get">
                    <label for="tecnicoElegido">Técnico:</label>
                    <select id="tecnicoElegido" name="tecnico" required>
                        <option value="">Selecciona técnico</option>
                        <?php foreach ($tecnicos as $tecnico): ?>
                            <option value="<?= (int) $tecnico['id_tecnico'] ?>" <?= $tecnicoActual !== null && (int) $tecnicoActual['id_tecnico'] === (int) $tecnico['id_tecnico'] ? 'selected' : '' ?>>
                                <?= escapar($tecnico['nombre'] . ' ' . $tecnico['apellido'] . ' - ' . $tecnico['especialidad']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <button type="submit">Ver mis reparaciones</button>
                </form>
            </section>


            <?php if ($tecnicoActual !== null): ?>

            <section>
                <!-- tarjetitas del resumen, el estilo sale del css (section > div) -->
                <h2>Resumen de <?= escapar($tecnicoActual['nombre'] . ' ' . $tecnicoActual['apellido']) ?></h2>
                <div>
                    <h3>Reparaciones activas</h3>
                    <p id="resumenActivas"><?= count($activas) ?></p>
                </div>
                <div>
                    <h3>En reparación</h3>
                    <p id="resumenEnReparacion"><?= $totalEnReparacion ?></p>
                </div>
                <div>
                    <h3>Esperando repuesto</h3>
                    <p id="resumenSinStock"><?= $totalSinStock ?></p>
                </div>
                <div>
                    <h3>Terminadas</h3>
                    <p id="resumenTerminadas"><?= count($historial) ?></p>
                </div>
            </section>


            <section>
                <!-- reparaciones activas con los botones de iniciar y terminar -->
                <h2>Reparaciones asignadas</h2>
                <table>
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Cliente</th>
                            <th>Teléfono del cliente</th>
                            <th>Equipo</th>
                            <th>Accesorios</th>
                            <th>Falla reportada</th>
                            <th>Estado</th>
                            <th>Fecha de ingreso</th>
                            <th>Llegada del repuesto</th>
                            <th>Duración (días)</th>
                            <th>Entrega estimada</th>
                            <th>Repuesto</th>
                            <th>Costo</th>
                            <th>Acciones</th>
                        </tr>
                    </thead>
                    <tbody id="tablaAsignadas">
                        <?php if (!$activas): ?>
                            <tr><td colspan="14">No tienes reparaciones activas.</td></tr>
                        <?php endif; ?>
                        <?php foreach ($activas as $fila): ?>
                            <tr>
                                <td><?= (int) $fila['id_reparacion'] ?></td>
                                <td><?= mostrar($fila['cliente']) ?></td>
                                <td><?= mostrar($fila['telefono']) ?></td>
                                <td><?= mostrar($fila['marca_telefono'] . ' ' . $fila['modelo_telefono_cliente'] . ' (' . $fila['color_telefono'] . ')') ?></td>
                                <td><?= mostrar($fila['accesorios_incluidos']) ?></td>
                                <td><?= mostrar($fila['falla_reportada']) ?></td>
                                <td><?= mostrar($fila['estado']) ?></td>
                                <td><?= mostrar($fila['fecha_ingreso']) ?></td>
                                <td><?= estaCotizada($fila) ? Guion($fila['fecha_llegada_repuesto']) : '-' ?></td>
                                <td><?= tieneCotizacion($fila) ? (int) $fila['duracion_dias'] : '-' ?></td>
                                <td><?= tieneCotizacion($fila) ? Guion($fila['entrega_estimada']) : '-' ?></td>
                                <td><?= estaCotizada($fila) ? Guion($fila['repuestos']) : '-' ?></td>
                                <td><?= tieneCotizacion($fila) ? dinero($fila['costo_reparacion']) : (estaCotizada($fila) ? 'Por cotizar' : '-') ?></td>
                                <td>
                                    <?php if ($fila['decision_cliente'] === 'Pendiente' && (int) $fila['aplica_oferta_telefono'] === 1): ?>
                                        Esperando decisión del cliente (oferta de teléfono nuevo)
                                    <?php elseif (in_array($fila['estado'], ['Cotizada', 'Sin Stock'], true) && $fila['decision_cliente'] === 'Reparar' && $fila['repuestos'] !== null): ?>
                                        <form action="tecnico.php" method="post">
                                            <input type="hidden" name="token" value="<?= escapar($_SESSION['token']) ?>">
                                            <input type="hidden" name="accion" value="iniciar">
                                            <input type="hidden" name="id_tecnico" value="<?= (int) $tecnicoActual['id_tecnico'] ?>">
                                            <input type="hidden" name="id_reparacion" value="<?= (int) $fila['id_reparacion'] ?>">
                                            <button type="submit">Iniciar reparación</button>
                                        </form>
                                    <?php elseif ($fila['estado'] === 'En Reparación'): ?>
                                        <form action="tecnico.php" method="post" data-confirmar="¿Marcar la reparación como terminada? Se dará de baja el repuesto.">
                                            <input type="hidden" name="token" value="<?= escapar($_SESSION['token']) ?>">
                                            <input type="hidden" name="accion" value="terminar">
                                            <input type="hidden" name="id_tecnico" value="<?= (int) $tecnicoActual['id_tecnico'] ?>">
                                            <input type="hidden" name="id_reparacion" value="<?= (int) $fila['id_reparacion'] ?>">
                                            <button type="submit">Marcar como reparado</button>
                                        </form>
                                    <?php else: ?>
                                        Falta cotizar
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </section>


            <section>
                <!-- form para cotizar, los campos cambian segun el repuesto q se escoja (ver script de abajo) -->
                <h2>Cotizar reparación</h2>
                <form action="tecnico.php" method="post">
                    <input type="hidden" name="token" value="<?= escapar($_SESSION['token']) ?>">
                    <input type="hidden" name="accion" value="cotizar">
                    <input type="hidden" name="id_tecnico" value="<?= (int) $tecnicoActual['id_tecnico'] ?>">

                    <div>
                        <label for="reparacionCotizar">Reparación:</label>
                        <select id="reparacionCotizar" name="id_reparacion" required>
                            <option value="">Selecciona reparación</option>
                            <?php foreach ($activas as $fila): ?>
                                <?php if (in_array($fila['estado'], $estadosCotizables, true)): ?>
                                    <option value="<?= (int) $fila['id_reparacion'] ?>" data-marca="<?= mostrar($fila['marca_telefono']) ?>" data-modelo="<?= mostrar($fila['modelo_telefono_cliente']) ?>">
                                        #<?= (int) $fila['id_reparacion'] ?> - <?= mostrar($fila['modelo_telefono_cliente'] . ' - ' . $fila['falla_reportada']) ?>
                                    </option>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div>
                        <label for="repuestoCotizar">Repuesto:</label>
                        <select id="repuestoCotizar" name="id_repuesto" required>
                            <option value="">Selecciona repuesto</option>
                            <?php foreach ($repuestos as $repuesto): ?>
                                <option value="<?= (int) $repuesto['id_producto'] ?>" data-marca="<?= mostrar($repuesto['marca']) ?>" data-modelo="<?= mostrar($repuesto['modelo']) ?>" data-stock="<?= (int) $repuesto['stock'] ?>">
                                    <?= mostrar($repuesto['nombre'] . ' - ' . $repuesto['modelo']) ?> - Stock: <?= (int) $repuesto['stock'] ?> - <?= dinero($repuesto['precio']) ?>
                                </option>
                            <?php endforeach; ?>
                            <option value="sin_repuesto">No hay repuesto</option>
                        </select>
                    </div>

                    <div>
                        <label for="manoObra">Mano de obra ($):</label>
                        <input type="number" id="manoObra" name="mano_obra" min="0" max="99999" step="0.01" placeholder="Ej. 20" required>
                    </div>

                    <div>
                        <label for="duracionDias">Días estimados:</label>
                        <input type="number" id="duracionDias" name="duracion_dias" min="1" max="60" step="1" placeholder="Ej. 3" required>
                    </div>

                    <div>
                        <label for="fechaLlegada">Fecha de llegada del repuesto (si no hay stock; debe ser lunes):</label>
                        <input type="date" id="fechaLlegada" name="fecha_llegada" min="<?= date('Y-m-d') ?>">
                    </div>

                    <div>
                        <label for="notaTecnica">Nota técnica (obligatoria si no hay repuesto):</label>
                        <textarea id="notaTecnica" name="nota_tecnica" maxlength="500" rows="3" placeholder="Ej. Se cambia la pantalla completa"></textarea>
                    </div>

                    <button type="submit">Guardar cotización</button>
                </form>
            </section>


            <section>
                <!-- las q ya se terminaron o se entregaron -->
                <h2>Historial de reparaciones</h2>
                <table>
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Cliente</th>
                            <th>Equipo</th>
                            <th>Falla reportada</th>
                            <th>Repuesto</th>
                            <th>Nota técnica</th>
                            <th>Estado</th>
                            <th>Fecha de ingreso</th>
                            <th>Inicio</th>
                            <th>Fin de reparación</th>
                            <th>Fecha de entrega</th>
                            <th>Costo</th>
                        </tr>
                    </thead>
                    <tbody id="tablaHistorial">
                        <?php if (!$historial): ?>
                            <tr><td colspan="12">Todavía no hay reparaciones terminadas.</td></tr>
                        <?php endif; ?>
                        <?php foreach ($historial as $fila): ?>
                            <tr>
                                <td><?= (int) $fila['id_reparacion'] ?></td>
                                <td><?= mostrar($fila['cliente']) ?></td>
                                <td><?= mostrar($fila['marca_telefono'] . ' ' . $fila['modelo_telefono_cliente']) ?></td>
                                <td><?= mostrar($fila['falla_reportada']) ?></td>
                                <td><?= Guion($fila['repuestos']) ?></td>
                                <td><?= Guion($fila['nota_tecnica']) ?></td>
                                <td><?= mostrar($fila['estado']) ?></td>
                                <td><?= mostrar($fila['fecha_ingreso']) ?></td>
                                <td><?= Guion($fila['fecha_inicio_real']) ?></td>
                                <td><?= Guion($fila['fecha_fin_reparacion']) ?></td>
                                <td><?= Guion($fila['fecha_entrega']) ?></td>
                                <td><?= (float) $fila['costo_reparacion'] > 0 ? dinero($fila['costo_reparacion']) : '-' ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </section>


            <section>
                <!-- para q el tecnico vea q hay en stock antes de cotizar -->
                <h2>Repuestos en inventario</h2>
                <table>
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Repuesto</th>
                            <th>Marca</th>
                            <th>Modelo</th>
                            <th>Stock</th>
                            <th>Ubicación física</th>
                            <th>Precio</th>
                        </tr>
                    </thead>
                    <tbody id="tablaRepuestos">
                        <?php if (!$repuestos): ?>
                            <tr><td colspan="7">No hay repuestos registrados.</td></tr>
                        <?php endif; ?>
                        <?php foreach ($repuestos as $repuesto): ?>
                            <tr>
                                <td><?= (int) $repuesto['id_producto'] ?></td>
                                <td><?= mostrar($repuesto['nombre']) ?></td>
                                <td><?= mostrar($repuesto['marca']) ?></td>
                                <td><?= mostrar($repuesto['modelo']) ?></td>
                                <td><?= (int) $repuesto['stock'] === 0 ? 'Sin stock' : (int) $repuesto['stock'] ?></td>
                                <td><?= mostrar($repuesto['ubicacion_fisica']) ?></td>
                                <td><?= dinero($repuesto['precio']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </section>

            <?php endif; ?>

        </main>
        <!-- Pop up de confirmacion-->
        <dialog id="popupConfirmar">
            <h3>Confirmar</h3>
            <p id="popupConfirmarTexto"></p>
            <form method="dialog">
                <button type="submit" value="si">Sí, marcar como reparado</button>
                <button type="submit" value="no">Cancelar</button>
            </form>
        </dialog>

        <script>
            // En este caso los formularios con data confirmar piden confirmación en el pop up antes de enviarse.
            (function () {
                var dialogo = document.getElementById('popupConfirmar');
                var texto = document.getElementById('popupConfirmarTexto');
                var pendiente = null;

                document.querySelectorAll('form[data-confirmar]').forEach(function (formulario) {
                    formulario.addEventListener('submit', function (evento) {
                        evento.preventDefault();
                        if (typeof dialogo.showModal !== 'function') {
                            // Navegador sin <dialog>: se usa la confirmación básica.
                            if (window.confirm(formulario.dataset.confirmar)) { formulario.submit(); }
                            return;
                        }
                        pendiente = formulario;
                        texto.textContent = formulario.dataset.confirmar;
                        dialogo.showModal();
                    });
                });

                dialogo.addEventListener('close', function () {
                    // Solo se envia si se pulso el botón de confirmar .
                    if (dialogo.returnValue === 'si' && pendiente) {
                        pendiente.submit();
                    }
                    pendiente = null;
                    dialogo.returnValue = '';
                });
            })();
        </script>
        <script>
            // El formulario de cotizar cambia según el caso:
            // A) repuesto con stock mano de obra y días.
            // B) repuesto sin stock mano de obra, días y fecha de llegada.
            // C) No hay repuesto solo fecha de llegada y nota técnica.
            (function () {
                var reparacion = document.getElementById('reparacionCotizar');
                var repuesto = document.getElementById('repuestoCotizar');
                var mano = document.getElementById('manoObra');
                var dias = document.getElementById('duracionDias');
                var fecha = document.getElementById('fechaLlegada');
                var nota = document.getElementById('notaTecnica');

                // Copia de los repuestos para poder filtrarlos por el equipo elegido.
                var todos = Array.from(repuesto.options).filter(function (o) { return o.dataset.modelo !== undefined; });
                var placeholder = repuesto.options[0];
                var sinRepuesto = repuesto.querySelector('option[value="sin_repuesto"]');

                function usar(campo, activo, obligatorio) {
                    campo.disabled = !activo;
                    campo.required = activo && obligatorio;
                    if (!activo) { campo.value = ''; }
                }

                // prende o apaga los campos segun si hay stock o no hay repuesto
                function ajustarCampos() {
                    var valor = repuesto.value;
                    if (valor === 'sin_repuesto') {
                        usar(mano, false, false);
                        usar(dias, false, false);
                        usar(fecha, true, true);
                        nota.required = true;
                        return;
                    }
                    nota.required = false;
                    usar(mano, true, true);
                    usar(dias, true, true);
                    var opcion = repuesto.options[repuesto.selectedIndex];
                    var sinStock = valor !== '' && parseInt(opcion.dataset.stock, 10) < 1;
                    usar(fecha, sinStock, true);
                }

                // solo muestra los repuestos de la misma marca y modelo del equipo
                function filtrarRepuestos() {
                    var elegida = reparacion.options[reparacion.selectedIndex];
                    var marca = (elegida.dataset.marca || '').trim().toLowerCase();
                    var modelo = (elegida.dataset.modelo || '').trim().toLowerCase();
                    repuesto.innerHTML = '';
                    repuesto.appendChild(placeholder);
                    if (reparacion.value !== '') {
                        todos.forEach(function (o) {
                            if (o.dataset.marca.trim().toLowerCase() === marca && o.dataset.modelo.trim().toLowerCase() === modelo) {
                                repuesto.appendChild(o);
                            }
                        });
                        repuesto.appendChild(sinRepuesto);
                    }
                    repuesto.value = '';
                    ajustarCampos();
                }

                reparacion.addEventListener('change', filtrarRepuestos);
                repuesto.addEventListener('change', ajustarCampos);
                filtrarRepuestos();
            })();
        </script>
    </body>
</html>