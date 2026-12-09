<?php
declare(strict_types=1);

require __DIR__ . '/conexion.php';
//comentarios de andy y jeremy proyecto en xampp con php
date_default_timezone_set('America/Guayaquil');
session_start();
//token de la sesion para los formularios
$_SESSION['token'] ??= bin2hex(random_bytes(32));
$mensaje = $_SESSION['mensaje'] ?? '';
unset($_SESSION['mensaje']);
$sinStock = null; //reparacion que espera repuesto se llena mas abajo

//variables que usa el html si algo falla quedan vacias
$error = '';
$entrada = [];
$cedula = '';
$cliente = null;
$listaClientes = [];
$reparaciones = [];
$oferta = null;
$catalogo = []; //marcas con sus modelos sacados del invetario
$estadosCancelables = ['Solicitada', 'Asignada', 'Sin Stock', 'Cotizada'];



//pasa los caracteres raros a texto que acepta el html
function escapar(string $texto): string
{
    return htmlspecialchars($texto, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}



//muestra lo que venga de la bd si es null sale vacio
function mostrar(mixed $valor): string
{
    return $valor === null ? '' : escapar((string) $valor);
}


//igual que la de arriba pero si viene vacio pone un guion
function Guion(mixed $valor): string
{
    $texto = $valor === null ? '' : trim((string) $valor);
    return $texto === '' ? '-' : escapar($texto);
}


//ya esta cotizada si no esta en solicitada asignada o cancelada
function Estacotizada(array $fila): bool
{
    return !in_array($fila['estado'], ['Solicitada', 'Asignada', 'Cancelada'], true);
}


//para que salga como plata con el signo de dolar
function dinero(mixed $valor): string
{
    return '$' . number_format((float) $valor, 2, '.', '');
}


//lee un campo del form y le quita los espacios
function leerTexto(array $datos, string $campo): string
{
    $valor = $datos[$campo] ?? '';
    return is_string($valor) ? trim($valor) : '';
}


//busca al cliente por cedula si no existe sale error
function buscarCliente(PDO $pdo, string $cedula): array
{
    if (!preg_match('/\A\d{10}\z/', $cedula)) {
        throw new InvalidArgumentException('La cédula debe tener exactamente 10 dígitos.');
    }
    $consulta = $pdo->prepare('SELECT id_cliente, cedula, nombre, apellido, telefono FROM clientes WHERE cedula = ?');
    $consulta->execute([$cedula]);
    $encontrado = $consulta->fetch();
    if (!$encontrado) {
        throw new InvalidArgumentException('No existe un cliente con esa cédula. Acércate a administración para registrarte.');
    }
    return $encontrado;
}


//busca la reparacion y revisa que sea de este cliente
function buscarReparacion(PDO $pdo, int $idReparacion, int $idCliente): array
{
    $consulta = $pdo->prepare('SELECT * FROM reparaciones WHERE id_reparacion = ? AND id_cliente = ?');
    $consulta->execute([$idReparacion, $idCliente]);
    $reparacion = $consulta->fetch();
    if (!$reparacion) {
        throw new InvalidArgumentException('La reparación no existe o no es tuya.');
    }
    return $reparacion;
}



try {
    $pdo = conectar();

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $entrada = $_POST;
        $cedula = leerTexto($entrada, 'cedula');

        try {
            $token = $entrada['token'] ?? null;
            //comparo el token si no coincide no se hace nada
            if (!is_string($token) || !hash_equals($_SESSION['token'], $token)) {
                throw new InvalidArgumentException('Recarga la página y vuelve a enviar el formulario.');
            }

            //todas las acciones piden la cedula del cliente
            $datosCliente = buscarCliente($pdo, $cedula);
            $idCliente = (int) $datosCliente['id_cliente'];

            switch ($entrada['accion'] ?? '') {
                case 'solicitar':
                    //el cliente deja su cel y se guarda la solicitud
                    $marca = leerTexto($entrada, 'marca');
                    $modelo = leerTexto($entrada, 'modelo');
                    $color = leerTexto($entrada, 'color');
                    $accesorios = leerTexto($entrada, 'accesorios');
                    $falla = leerTexto($entrada, 'falla');

                    if (!preg_match('/\A[\p{L}\p{M}\p{N} ]{1,60}\z/u', $marca)) {
                        throw new InvalidArgumentException('La marca solo admite letras, números y espacios, sin caracteres especiales.');
                    }
                    if (!preg_match('/\A[\p{L}\p{M}\p{N} ]{1,100}\z/u', $modelo)) {
                        throw new InvalidArgumentException('El modelo solo admite letras, números y espacios, sin caracteres especiales.');
                    }

                    //se acepta cualquier marca y modelo si ya estan en el inventario se guardan
                    //igual que alla para que la oferta del cel nuevo coincida
                    //si no estan se guardan como los escribio el cliente
                    $trabajamos = $pdo->prepare('SELECT marca, modelo FROM productos WHERE marca = ? AND modelo = ? LIMIT 1');
                    $trabajamos->execute([$marca, $modelo]);
                    $conocido = $trabajamos->fetch();
                    if ($conocido) {
                        $marca = $conocido['marca'];
                        $modelo = $conocido['modelo'];
                    } 

                    if (!preg_match('/\A[\p{L}\p{M} ]{1,40}\z/u', $color)) {
                        throw new InvalidArgumentException('El color solo admite letras y espacios.');
                    }
                    if (mb_strlen($accesorios) > 150) {
                        throw new InvalidArgumentException('Los accesorios admiten hasta 150 caracteres.');
                    }
                    if ($falla === '' || mb_strlen($falla) > 500) {
                        throw new InvalidArgumentException('Describe la falla (hasta 500 caracteres).');
                    }

                    //guardo la solicitud el estado queda en solicitada por defecto en la bd
                    $insertar = $pdo->prepare(
                        'INSERT INTO reparaciones (id_cliente, marca_telefono, modelo_telefono_cliente, color_telefono, accesorios_incluidos, falla_reportada, fecha_ingreso) '
                        . 'VALUES (?, ?, ?, ?, ?, ?, CURDATE())' //los signos de pregunta se llenan con lo del arreglo
                    );
                    $insertar->execute([$idCliente, $marca, $modelo, $color, $accesorios === '' ? null : $accesorios, $falla]);

                    $_SESSION['mensaje'] = 'Solicitud #' . $pdo->lastInsertId() . ' registrada. Espera que se te asigne un técnico.';
                    break;


                case 'decidir':
                    //el cliente escoje si repara su cel o se lleva uno nuevo
                    $idReparacion = filter_var($entrada['id_reparacion'] ?? '', FILTER_VALIDATE_INT, [
                        'options' => ['min_range' => 1],
                    ]);
                    if ($idReparacion === false) {
                        throw new InvalidArgumentException('La reparación no es válida.');
                    }
                    $reparacion = buscarReparacion($pdo, $idReparacion, $idCliente);

                    if ($reparacion['estado'] !== 'Cotizada' || (int) $reparacion['aplica_oferta_telefono'] !== 1 || $reparacion['decision_cliente'] !== 'Pendiente') {
                        throw new InvalidArgumentException('Esta reparación no tiene una oferta de teléfono pendiente.');
                    }

                    $decision = $entrada['decision'] ?? '';

                    if ($decision === 'Reparar') {
                        $cambiar = $pdo->prepare("UPDATE reparaciones SET decision_cliente = 'Reparar' WHERE id_reparacion = ?");
                        $cambiar->execute([$idReparacion]);
                        $_SESSION['mensaje'] = 'Elegiste reparar tu teléfono. El técnico continuará con la reparación.';

                    } elseif ($decision === 'Telefono Nuevo') {
                        //se entrega el cel nuevo y se da de baja del inventario
                        $pdo->beginTransaction();

                        //si acepta el cel nuevo se descuenta uno del inventario
                        $descontar = $pdo->prepare('UPDATE productos SET stock = stock - 1 WHERE id_producto = ? AND stock >= 1');
                        $descontar->execute([$reparacion['id_telefono_ofrecido']]);
                        if ($descontar->rowCount() !== 1) {
                            throw new InvalidArgumentException('El teléfono nuevo ya no tiene stock. Elige reparar o vuelve más tarde.');
                        }

                        $movimiento = $pdo->prepare(
                            "INSERT INTO movimientos_inventario (id_producto, tipo_movimiento, cantidad, fecha_movimiento, observacion) "
                            . "VALUES (?, 'Venta Teléfono', 1, CURDATE(), ?)"
                        );
                        $movimiento->execute([$reparacion['id_telefono_ofrecido'], 'Teléfono nuevo de la reparación #' . $idReparacion]);

                        $cambiar = $pdo->prepare("UPDATE reparaciones SET decision_cliente = 'Telefono Nuevo', estado = 'Teléfono Aceptado' WHERE id_reparacion = ?");
                        $cambiar->execute([$idReparacion]);

                        $pdo->commit();
                        $_SESSION['mensaje'] = 'Aceptaste el teléfono nuevo. Acércate a retirarlo.';

                    } else {
                        throw new InvalidArgumentException('Elige reparar o aceptar el teléfono nuevo.');
                    }
                    break;


                case 'cancelar':
                    //el cliente puede cancelar mientars no empiece la reparacion
                    $idReparacion = filter_var($entrada['id_reparacion'] ?? '', FILTER_VALIDATE_INT, [
                        'options' => ['min_range' => 1],
                    ]);
                    if ($idReparacion === false) {
                        throw new InvalidArgumentException('La reparación no es válida.');
                    }
                    $reparacion = buscarReparacion($pdo, $idReparacion, $idCliente);

                    if (!in_array($reparacion['estado'], $estadosCancelables, true)) {
                        throw new InvalidArgumentException('Ya no se puede cancelar: la reparación está ' . $reparacion['estado'] . '.');
                    }

                    $cambiar = $pdo->prepare("UPDATE reparaciones SET estado = 'Cancelada' WHERE id_reparacion = ?");
                    $cambiar->execute([$idReparacion]);
                    $_SESSION['mensaje'] = 'La reparación #' . $idReparacion . ' fue cancelada.';
                    break;


                default:
                    throw new InvalidArgumentException('Acción no válida.');
            }

            //redirijo para que no se mande dos veces si recargan
            header('Location: cliente.php?cedula=' . urlencode($cedula), true, 303);
            exit;

        } catch (InvalidArgumentException $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack(); //deshace lo que alcanzo a guardar
            }
            http_response_code(422);
            $error = $exception->getMessage();
        }
    } else {
        $cedula = is_string($_GET['cedula'] ?? null) ? trim($_GET['cedula']) : '';
    }

    //clientes para el select se escoje por nombre y la cedula va escondida
    $listaClientes = $pdo->query(
        'SELECT cedula, nombre, apellido FROM clientes ORDER BY nombre, apellido'
    )->fetchAll();

    //marcas y modelos con los que trabajamos salen del inventario asi que si el admin
    //mete una marca o modelo nuevo aparece solito en el form del cliente
    foreach ($pdo->query('SELECT DISTINCT marca, modelo FROM productos ORDER BY marca, modelo')->fetchAll() as $fila) {
        $catalogo[$fila['marca']][] = $fila['modelo'];
    }

    //si hay cedula busco al cliente y sus reparaciones
    if (preg_match('/\A\d{10}\z/', $cedula)) {
        $consulta = $pdo->prepare('SELECT id_cliente, cedula, nombre, apellido, telefono FROM clientes WHERE cedula = ?');
        $consulta->execute([$cedula]);
        $cliente = $consulta->fetch() ?: null;

        if ($cliente === null && $error === '') {
            $error = 'No existe un cliente con esa cédula. Acércate a administración para registrarte.';
        }
    } elseif ($cedula !== '' && $error === '') {
        $error = 'La cédula debe tener exactamente 10 dígitos.';
    }

    if ($cliente !== null) {
        $consulta = $pdo->prepare(
            "SELECT r.id_reparacion, r.marca_telefono, r.modelo_telefono_cliente, r.color_telefono, r.falla_reportada, "
            . "CASE WHEN r.estado = 'Teléfono Aceptado' AND r.fecha_entrega IS NOT NULL THEN COALESCE(p.precio, r.costo_reparacion) ELSE r.costo_reparacion END AS costo_reparacion, r.aplica_oferta_telefono, r.decision_cliente, r.estado, r.fecha_ingreso, r.fecha_llegada_repuesto, "
            . "r.duracion_dias, r.fecha_fin_reparacion, r.fecha_entrega, "
            . "DATE_ADD(COALESCE(r.fecha_inicio_real, r.fecha_llegada_repuesto, r.fecha_ingreso), INTERVAL r.duracion_dias DAY) AS entrega_estimada, "
            . "CONCAT(t.nombre, ' ', t.apellido) AS tecnico, p.nombre AS telefono_nuevo, p.precio AS precio_nuevo "
            . 'FROM reparaciones r '
            . 'LEFT JOIN tecnicos t ON t.id_tecnico = r.id_tecnico '
            . 'LEFT JOIN productos p ON p.id_producto = r.id_telefono_ofrecido '
            . 'WHERE r.id_cliente = ? ORDER BY r.id_reparacion DESC'
        );
        $consulta->execute([$cliente['id_cliente']]);
        $reparaciones = $consulta->fetchAll();

        //reparacion esperando repuesto con fecha de llegada
        //se le pregunta una vez por sesion si quiere seguir
        foreach ($reparaciones as $fila) {
            if ($sinStock === null && $fila['estado'] === 'Sin Stock' && $fila['fecha_llegada_repuesto'] !== null
                && empty($_SESSION['aviso_sin_stock'][(int) $fila['id_reparacion']])) {
                $sinStock = $fila;
            }
        }

        //la primera oferta de cel pendiente sale en un pop up
        foreach ($reparaciones as $fila) {
            if ($oferta === null && $fila['estado'] === 'Cotizada' && (int) $fila['aplica_oferta_telefono'] === 1 && $fila['decision_cliente'] === 'Pendiente') {
                $oferta = $fila;
            }
        }
    }

} catch (PDOException $exception) {
    //el error se guarda en el log y aqui se muestra el mensaje
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    http_response_code(500);
    error_log($exception->getMessage());
    $error = 'Falla en la consulta a la base de datos.';
}
?>

<!DOCTYPE html>
<html lang="es">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>FIXTECH - Portal del Cliente</title>
        <link rel="stylesheet" href="../css/estilos.css">
    </head>
    <body>
        <header>
            <h1>Portal del Cliente</h1>
            <nav>
                <a href="../index.php">Administrador</a>
                <a href="tecnico.php">Técnico</a>
                <a href="cliente.php">Cliente</a>
            </nav>
        </header>

        <main>
            <!--pop up de mensajes se cierra con el boton sin javascript-->
            <?php if ($error !== '' || $mensaje !== ''): ?>
                <dialog id="popup" open>
                    <h3><?= $error !== '' ? 'Atención' : 'Aviso' ?></h3>
                    <p role="<?= $error !== '' ? 'alert' : 'status' ?>"><?= escapar($error !== '' ? $error : $mensaje) ?></p>
                    <form method="dialog">
                        <button type="submit">Cerrar</button>
                    </form>
                </dialog>

            <!--pop up de reparacion en espera el tecnico ya reviso el equipo y falta el repuesto-->
            <?php elseif ($sinStock !== null): ?>
                <?php $_SESSION['aviso_sin_stock'][(int) $sinStock['id_reparacion']] = true; //sale solo una vez por sesion ?>
                <dialog id="popupSinStock" open>
                    <h3>Repuesto en espera</h3>
                    <p role="status">
                        Tu <?= mostrar($sinStock['marca_telefono'] . ' ' . $sinStock['modelo_telefono_cliente']) ?> (reparación #<?= (int) $sinStock['id_reparacion'] ?>)
                        necesita un repuesto que no tenemos por ahora. Llega el <?= mostrar($sinStock['fecha_llegada_repuesto']) ?>.
                        ¿Deseas esperar?
                    </p>
                    <form method="dialog">
                        <button type="submit">Continuar reparación</button>
                    </form>
                    <form action="cliente.php" method="post">
                        <input type="hidden" name="token" value="<?= escapar($_SESSION['token']) ?>">
                        <input type="hidden" name="accion" value="cancelar">
                        <input type="hidden" name="cedula" value="<?= escapar($cedula) ?>">
                        <input type="hidden" name="id_reparacion" value="<?= (int) $sinStock['id_reparacion'] ?>">
                        <button type="submit">Cancelar reparación</button>
                    </form>
                </dialog>

            <!--pop up de la oferta cuando reparar cuesta mas de la mitad del cel nuevo-->
            <?php elseif ($oferta !== null): ?>
                <dialog id="popupOferta" open>
                    <h3>Te ofrecemos un teléfono nuevo</h3>
                    <p>
                        Reparar tu <?= mostrar($oferta['marca_telefono'] . ' ' . $oferta['modelo_telefono_cliente']) ?>
                        cuesta <?= dinero($oferta['costo_reparacion']) ?>, más del 50% de un
                        <?= mostrar($oferta['telefono_nuevo']) ?> nuevo (<?= dinero($oferta['precio_nuevo']) ?>).
                    </p>
                    <form action="cliente.php" method="post">
                        <input type="hidden" name="token" value="<?= escapar($_SESSION['token']) ?>">
                        <input type="hidden" name="accion" value="decidir">
                        <input type="hidden" name="cedula" value="<?= escapar($cedula) ?>">
                        <input type="hidden" name="id_reparacion" value="<?= (int) $oferta['id_reparacion'] ?>">
                        <button type="submit" name="decision" value="Telefono Nuevo">Aceptar teléfono nuevo</button>
                        <button type="submit" name="decision" value="Reparar">Prefiero reparar</button>
                    </form>
                    <form method="dialog">
                        <button type="submit">Decidir después</button>
                    </form>
                </dialog>
            <?php endif; ?>


            <section>
                <!--el cliente escoje su nombre la cedula va escondida en el value del select-->
                <h2>Consultar mis reparaciones</h2>
                <form action="cliente.php" method="get">
                    <label for="clienteElegido">Cliente:</label>
                    <select id="clienteElegido" name="cedula" required>
                        <option value="">Selecciona cliente</option>
                        <?php foreach ($listaClientes as $opcion): ?>
                            <option value="<?= escapar($opcion['cedula']) ?>" <?= $opcion['cedula'] === $cedula ? 'selected' : '' ?>>
                                <?= escapar($opcion['nombre'] . ' ' . $opcion['apellido']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <button type="submit">Ver mis reparaciones</button>
                </form>
            </section>


            <?php if ($cliente !== null): ?>

            <section>
                <!--datos del cliente que se escogio-->
                <h2>Mis datos</h2>
                <div>
                    <h3>Cliente</h3>
                    <p><?= mostrar($cliente['nombre'] . ' ' . $cliente['apellido']) ?></p>
                </div>
                <div>
                    <h3>Cédula</h3>
                    <p><?= mostrar($cliente['cedula']) ?></p>
                </div>
                <div>
                    <h3>Teléfono</h3>
                    <p><?= mostrar($cliente['telefono']) ?></p>
                </div>
                <div>
                    <h3>Reparaciones</h3>
                    <p><?= count($reparaciones) ?></p>
                </div>
            </section>


            <section>
                <!--todas sus reparaciones con estado costo y fecha estimada-->
                <h2>Mis reparaciones</h2>
                <table>
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Equipo</th>
                            <th>Falla reportada</th>
                            <th>Técnico</th>
                            <th>Estado</th>
                            <th>Fecha de ingreso</th>
                            <th>Llegada del repuesto</th>
                            <th>Entrega estimada</th>
                            <th>Fecha de entrega</th>
                            <th>Costo</th>
                            <th>Teléfono nuevo ofrecido</th>
                            <th>Acciones</th>
                        </tr>
                    </thead>
                    <tbody id="tablaMisReparaciones">
                        <?php if (!$reparaciones): ?>
                            <tr><td colspan="12">Todavía no tienes reparaciones registradas.</td></tr>
                        <?php endif; ?>
                        <?php foreach ($reparaciones as $fila): ?>
                            <tr>
                                <td><?= (int) $fila['id_reparacion'] ?></td>
                                <td><?= mostrar($fila['marca_telefono'] . ' ' . $fila['modelo_telefono_cliente'] . ' (' . $fila['color_telefono'] . ')') ?></td>
                                <td><?= mostrar($fila['falla_reportada']) ?></td>
                                <td><?= $fila['tecnico'] === null ? 'Por asignar' : mostrar($fila['tecnico']) ?></td>
                                <td><?= mostrar($fila['estado']) ?></td>
                                <td><?= mostrar($fila['fecha_ingreso']) ?></td>
                                <td><?= Guion($fila['fecha_llegada_repuesto']) ?></td>
                                <td><?= Estacotizada($fila) && (float) $fila['costo_reparacion'] > 0 && $fila['estado'] !== 'Teléfono Aceptado' ? Guion($fila['entrega_estimada']) : '-' ?></td>
                                <td>
                                    <!--entregado o telefono aceptado muestra la fecha real de entrega reparado muestra cuando se termino-->
                                    <?php if (in_array($fila['estado'], ['Entregado', 'Teléfono Aceptado'], true)): ?>
                                        <?= Guion($fila['fecha_entrega']) ?>
                                    <?php elseif ($fila['estado'] === 'Reparado'): ?>
                                        <?= Guion($fila['fecha_fin_reparacion']) ?>
                                    <?php else: ?>
                                        -
                                    <?php endif; ?>
                                </td>
                                <td><?= (float) $fila['costo_reparacion'] > 0 ? dinero($fila['costo_reparacion']) : 'Por cotizar' ?></td>
                                <td>
                                    <?php if ((int) $fila['aplica_oferta_telefono'] === 1): ?>
                                        <?= mostrar($fila['telefono_nuevo']) ?> (<?= dinero($fila['precio_nuevo']) ?>)
                                    <?php else: ?>
                                        -
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($fila['estado'] === 'Cotizada' && (int) $fila['aplica_oferta_telefono'] === 1 && $fila['decision_cliente'] === 'Pendiente'): ?>
                                        <form action="cliente.php" method="post">
                                            <input type="hidden" name="token" value="<?= escapar($_SESSION['token']) ?>">
                                            <input type="hidden" name="accion" value="decidir">
                                            <input type="hidden" name="cedula" value="<?= escapar($cedula) ?>">
                                            <input type="hidden" name="id_reparacion" value="<?= (int) $fila['id_reparacion'] ?>">
                                            <button type="submit" name="decision" value="Telefono Nuevo">Aceptar teléfono nuevo</button>
                                            <button type="submit" name="decision" value="Reparar">Reparar</button>
                                        </form>
                                    <?php endif; ?>
                                    <?php if (in_array($fila['estado'], $estadosCancelables, true)): ?>
                                        <form action="cliente.php" method="post" data-confirmar="¿Desea cancelar esta reparación?">
                                            <input type="hidden" name="token" value="<?= escapar($_SESSION['token']) ?>">
                                            <input type="hidden" name="accion" value="cancelar">
                                            <input type="hidden" name="cedula" value="<?= escapar($cedula) ?>">
                                            <input type="hidden" name="id_reparacion" value="<?= (int) $fila['id_reparacion'] ?>">
                                            <button type="submit">Cancelar</button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </section>


            <section>
                <!--aqui deja su cel marca modelo color y la falla-->
                <h2>Solicitar reparación</h2>
                <p>Recibimos cualquier marca y modelo. Un técnico revisará tu equipo y, si hace falta esperar un repuesto, te avisaremos la fecha de llegada.</p>
                <form action="cliente.php" method="post">
                    <input type="hidden" name="token" value="<?= escapar($_SESSION['token']) ?>">
                    <input type="hidden" name="accion" value="solicitar">
                    <input type="hidden" name="cedula" value="<?= escapar($cedula) ?>">

                    <div>
                        <label for="marcaTel">Marca:</label>
                        <input type="text" id="marcaTel" name="marca" list="listaMarcas" maxlength="60" placeholder="Ej. Samsung" pattern="[A-Za-zÁÉÍÓÚáéíóúÜüÑñ0-9 ]+" title="Solo letras, números y espacios." autocomplete="off" required>
                        <datalist id="listaMarcas">
                            <?php foreach (array_keys($catalogo) as $marcaCatalogo): ?>
                                <option value="<?= escapar((string) $marcaCatalogo) ?>"></option>
                            <?php endforeach; ?>
                        </datalist>
                    </div>

                    <div>
                        <label for="modeloTel">Modelo:</label>
                        <input type="text" id="modeloTel" name="modelo" list="listaModelos" maxlength="100" placeholder="Ej. Galaxy A54" pattern="[A-Za-zÁÉÍÓÚáéíóúÜüÑñ0-9 ]+" title="Solo letras, números y espacios." autocomplete="off" required>
                        <datalist id="listaModelos"></datalist>
                    </div>

                    <div>
                        <label for="colorTel">Color:</label>
                        <input type="text" id="colorTel" name="color" maxlength="40" placeholder="Ej. Negro" pattern="[A-Za-zÁÉÍÓÚáéíóúÜüÑñ ]+" title="Solo letras y espacios." required>
                    </div>

                    <div>
                        <label for="accesoriosTel">Accesorios que deja (opcional):</label>
                        <input type="text" id="accesoriosTel" name="accesorios" maxlength="150" placeholder="Ej. Funda y cargador">
                    </div>

                    <div>
                        <label for="fallaTel">Falla del teléfono:</label>
                        <textarea id="fallaTel" name="falla" maxlength="500" rows="3" placeholder="Ej. La pantalla no enciende" required></textarea>
                    </div>

                    <button type="submit">Enviar solicitud</button>
                </form>
                <!--filtro de marca a modelo los modelos salen del inventario-->
                <script>
                    (function () {
                        var catalogo = <?= json_encode($catalogo, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;
                        var marca = document.getElementById('marcaTel');
                        var modelo = document.getElementById('modeloTel'); //aqui se escribe libre

                        var lista = document.getElementById('listaModelos');

                        //sugiere modelos de la marca que puso igual puede escribir otro
                        function sugerir() {
                            var clave = Object.keys(catalogo).find(function (m) {
                                return m.toLowerCase() === marca.value.trim().toLowerCase();
                            });
                            lista.innerHTML = '';
                            (catalogo[clave] || []).forEach(function (nombre) {
                                var opcion = document.createElement('option');
                                opcion.value = nombre;
                                lista.appendChild(opcion);
                            });
                        }
                        marca.addEventListener('input', sugerir);
                    })();
                </script>
            </section>

            <?php endif; ?>

        </main>
        <!--pop up para confirmar en vez del cuadrito del navegador-->
        <dialog id="popupConfirmar">
            <h3>Confirmar</h3>
            <p id="popupConfirmarTexto"></p>
            <form method="dialog">
                <button type="submit" value="si">Sí, cancelar</button>
                <button type="submit" value="no">No, volver</button>
            </form>
        </dialog>

        <script>
            //los forms que tienen confirmar preguntan en el pop up antes de mandarse
            (function () {
                var dialogo = document.getElementById('popupConfirmar');
                var texto = document.getElementById('popupConfirmarTexto');
                var pendiente = null;

                document.querySelectorAll('form[data-confirmar]').forEach(function (formulario) {
                    formulario.addEventListener('submit', function (evento) {
                        evento.preventDefault();
                        if (typeof dialogo.showModal !== 'function') {
                            //si el navegador no tiene dialog sale el confirm normal
                            if (window.confirm(formulario.dataset.confirmar)) { formulario.submit(); }
                            return;
                        }
                        pendiente = formulario;
                        texto.textContent = formulario.dataset.confirmar;
                        dialogo.showModal();
                    });
                });

                dialogo.addEventListener('close', function () {
                    //solo se manda si le dan a confirmar con esc o cancelar no
                    if (dialogo.returnValue === 'si' && pendiente) {
                        pendiente.submit();
                    }
                    pendiente = null;
                    dialogo.returnValue = '';
                });
            })();
        </script>
    </body>
</html>