<?php
declare(strict_types=1);
date_default_timezone_set('America/Guayaquil');

$esLunes = date('N') === '1';
//$esLunes = true;
require __DIR__ . '/php/conexion.php';

session_start();
$_SESSION['token'] ??= bin2hex(random_bytes(32));
$mensaje = $_SESSION['mensaje'] ?? '';
unset($_SESSION['mensaje']);

    // Validaciones de consulta si algo falla.
        $error = '';
        $clientes = [];
        $entrada = [];
        $tecnicos = [];
        $productos = [];
        $todosProductos = [];  
        $movimientos = [];
        $limiteStockBajo = 2; 
       	$solicitudes = [];
        $tecnicosActivos = [];

        $reparaciones = [];
        $estadoFiltro = '';
        $tecnicoFiltro = 0;
        $categoriaFiltro = '';

    $resumen = ['activas' => 0, 'sin_stock' => 0, 'ganancia' => 0];

    $estadosValidos = [
        'Solicitada', 'Asignada', 'Sin Stock', 'Cotizada', 'En Reparación',
        'Teléfono Aceptado', 'Cancelada', 'Reparado', 'Entregado',
    ];


// Texto especial a un texto aceptado para HTML
function escapar(string $texto): string
{
    return htmlspecialchars($texto, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

// Leer texto me permite leer campos del formulario como texto ignorando espacios y si no existe me devuelve vacio.
function leerTexto(array $entrada, string $campo): string
{
    $valor = $entrada[$campo] ?? '';
    return is_string($valor) ? trim ($valor): '';
}



try {
    $pdo = conectar();

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $entrada = $_POST; // Guardar los campos de formulario

        try {
            $token = $entrada['token'] ?? null;
            if (!is_string($token) || !hash_equals($_SESSION['token'], $token)) {
                throw new InvalidArgumentException('Recarga la página y vuelve a enviar el formulario.');
            }
                // Envio el formulario de registro, se lee y quito espacios.
            switch ($entrada['accion'] ?? ''){
                case 'registrar_cliente':
                    // Aqui registro el cliente en la BD Nombre,apellido,Cedula y telefono

                    $nombre = $entrada['NombreCliente'] ?? '';
                    $nombre = is_string($nombre) ? trim($nombre) : '';
                    $apellido = $entrada['ApellidoCliente'] ?? '';  
                    $apellido = is_string($apellido) ? trim($apellido) : '';
                    $cedula = $entrada['CedulaCliente'] ?? '';
                    $cedula = is_string($cedula) ? trim($cedula) : '';
                    $telefono = $entrada['TelefonoCliente'] ?? '';
                    $telefono = is_string($telefono) ? trim($telefono) : '';

                    // Aqui valido mis campos de cliente
                    if (!preg_match('/\A[\p{L}\p{M} ]{1,80}\z/u', $nombre)) {
                        throw new InvalidArgumentException('Escribe los nombres con espaciado y sin caracteres especiales');
                    }
                    if (!preg_match('/\A[\p{L}\p{M} ]{1,80}\z/u', $apellido)) {
                        throw new InvalidArgumentException('Escribe los apellidos con espaciado y sin caracteres especiales ');
                    }
                    if (!preg_match('/\A\d{10}\z/', $cedula)) {
                        throw new InvalidArgumentException('La cédula debe tener exactamente 10 dígitos.');
                    }
                    if (!preg_match('/\A\d{10}\z/', $telefono)) {
                        throw new InvalidArgumentException('El teléfono debe tener exactamente 10 dígitos.');
                    }

                    // Validar cedula no repetida.
                    $existe = $pdo-> prepare('SELECT COUNT(*) FROM clientes WHERE cedula = ?');
                    $existe-> execute([$cedula]);
                    if ((int) $existe->fetchColumn() > 0) {
                        throw new InvalidArgumentException('Ya existe el cliente');
                    }

                    // Guardo en la BD. 
                    $insertar = $pdo->prepare(
                        'INSERT INTO clientes (cedula, nombre, apellido, telefono) VALUES (?, ?, ?, ?)' // Los ? son los valores en mi arreglo
                    );
                    $insertar->execute([$cedula, $nombre, $apellido, $telefono]);

                    // Mensaje
                    $_SESSION['mensaje'] = "El cliente $nombre $apellido se registro exitosamente.";
                    break;


                case 'eliminar_cliente':
                    $idCliente = filter_var($entrada['idCliente'] ?? '', FILTER_VALIDATE_INT, [
                        'options' => ['min_range' => 1],
                    ]);
                    if ($idCliente === false) {
                        throw new InvalidArgumentException('El identificador del cliente es inválido.');
                    }

                    // Un cliente con reparaciones registradas no se elimina: quedaría historial sin dueño.
                    $revisar = $pdo->prepare('SELECT COUNT(*) FROM reparaciones WHERE id_cliente = ?');
                    $revisar->execute([$idCliente]);
                    if ((int) $revisar->fetchColumn() > 0) {
                        throw new InvalidArgumentException('No se puede eliminar: el cliente tiene reparaciones registradas.');
                    }

                    $eliminar = $pdo->prepare('DELETE FROM clientes WHERE id_cliente = ?');
                    $eliminar->execute([$idCliente]);

                    $_SESSION['mensaje'] = $eliminar->rowCount() === 1
                        ? 'Cliente eliminado correctamente.'
                        : 'El cliente ya no existe.';
                    break;

                case 'registrar_tecnico':
                    
                    $nombre = $entrada['nombreTec'] ?? '';
                    $nombre = is_string($nombre) ? trim ($nombre) : '';
                    $apellido = $entrada['apellidoTec'] ?? '';
                    $apellido = is_string($apellido) ? trim($apellido) : '';
                    $cedula = $entrada['cedulaTec'] ?? '';
                    $cedula = is_string($cedula) ? trim ($cedula): '';
                    $telefono = $entrada['TelefonoTec'] ?? '';
                    $telefono = is_string($telefono) ? trim($telefono) : '';
                    $especialidad = $entrada['especialTec'] ?? '';
                    $especialidad = is_string($especialidad) ? trim($especialidad) : '';
                     
                    if (!preg_match('/\A[\p{L}\p{M} ]{1,80}\z/u', $nombre)) {
                        throw new InvalidArgumentException('Escribe los nombres con espaciado y sin caracteres especiales');
                    }
                    if (!preg_match('/\A[\p{L}\p{M} ]{1,80}\z/u', $apellido)) {
                        throw new InvalidArgumentException('Escribe los apellidos con espaciado y sin caracteres especiales');
                    }
                    if (!preg_match('/\A\d{10}\z/', $cedula)) {
                        throw new InvalidArgumentException('La cédula debe tener exactamente 10 dígitos.');
                    }
                    if (!preg_match('/\A\d{10}\z/', $telefono)) {
                        throw new InvalidArgumentException('El teléfono debe tener exactamente 10 dígitos.');
                    }
                    // La especialidad admite letras, espacios y comas (hasta 100 caracteres).
                    if (!preg_match('/\A[\p{L}\p{M} ,]{1,100}\z/u', $especialidad)) {
                        throw new InvalidArgumentException('La especialidad solo admite letras, espacios y comas');
                    }

                    $existe = $pdo-> prepare('SELECT COUNT(*) FROM tecnicos WHERE cedula = ?');
                    $existe-> execute([$cedula]);
                    if ((int) $existe->fetchColumn() > 0) {
                        throw new InvalidArgumentException('Ya existe el tecnico');
                    }
                    
                    $insertar = $pdo->prepare(
                        'INSERT INTO tecnicos (cedula, nombre, apellido, telefono, especialidad) VALUES (?, ?, ?, ?, ?)' // Los ? son los valores en mi arreglo
                    );
                    $insertar->execute([$cedula, $nombre, $apellido, $telefono, $especialidad]);
                    
                    $_SESSION['mensaje'] = "El técnico $nombre $apellido se registro correctamente.";
                    break;

                    // Valido que el estado sea mayor o igual a 1
                case 'cambiar_estado_tecnico':
                    $id = filter_var($entrada['id'] ?? '', FILTER_VALIDATE_INT, [
                        'options' => ['min_range' => 1],
                    ]);
                    if ($id === false) {
                        throw new InvalidArgumentException('El identificador del técnico es inválido.');
                    }
                    $cambiar = $pdo->prepare('UPDATE tecnicos SET activo = 1 - activo WHERE id_tecnico = ?');
                    $cambiar->execute([$id]);


                     $_SESSION['mensaje'] = $cambiar->rowCount() === 1  // Investigado: El rowCount es para saber que filas se modifico
                        ? 'Estado del técnico actualizado.'
                        : 'El técnico ya no existe.';
                    break;
                case 'registrar_producto':
                    $nombre = leerTexto($entrada, 'nombreProd');
                    $categoria = leerTexto($entrada, 'categoriaProd');
                    $subcategoria = leerTexto($entrada, 'subcategoriaProd');
                    $marca = leerTexto($entrada, 'MarcaProd');
                    $modelo = leerTexto($entrada, 'modeloProd');
                    $color = leerTexto($entrada, 'colorProd');
                    $ubicacion = leerTexto($entrada, 'ubicacionProd');
                    $precio = leerTexto($entrada, 'precioProd');

                    // En este punto realice la validacion de la entrada de datos. 
                     if (!preg_match('/\A[\p{L}\p{M}\p{N} ]{1,120}\z/u', $nombre)) {
                        throw new InvalidArgumentException('El nombre solo admite letras, números y espacios, sin caracteres especiales.');
                    }
                    if (!in_array($categoria, ['Repuesto', 'Telefono'], true)) {
                        throw new InvalidArgumentException('Selecciona una categoría válida.');
                    }
                    if (!preg_match('/\A[\p{L}\p{M}]{1,80}\z/u', $subcategoria)) {
                        throw new InvalidArgumentException('La subcategoría solo admite letras, sin números, espacios ni caracteres especiales.');
                    }
                    if (!preg_match('/\A[\p{L}\p{M}\p{N} ]{1,60}\z/u', $marca)) {
                        throw new InvalidArgumentException('La marca solo admite letras, números y espacios, sin caracteres especiales.');
                    }
                    if (!preg_match('/\A[\p{L}\p{M}\p{N} ]{1,100}\z/u', $modelo)) {
                        throw new InvalidArgumentException('El modelo solo admite letras, números y espacios, sin caracteres especiales.');
                    }
                    if (!preg_match('/\A[\p{L}\p{M} ]{1,40}\z/u', $color)) {
                        throw new InvalidArgumentException('El color solo admite letras y espacios.');
                    }
                    if (!preg_match('/\A[\p{L}\p{M}\p{N} ]{1,100}\z/u', $ubicacion)) {
                        throw new InvalidArgumentException('La ubicación solo admite letras, números y espacios.');
                    }
                    $stock = filter_var($entrada['stockProd'] ?? '', FILTER_VALIDATE_INT, [
                        'options' => ['min_range' => 0, 'max_range' => 100000],
                    ]);

                    if ($stock === false) {
                        throw new InvalidArgumentException('Debe ser un entero entre 0 y 100000.');
                    }
                    
                    if (!preg_match('/\A\d{1,8}(?:\.\d{1,2})?\z/', $precio) || (float) $precio < 0.01) {
                        throw new InvalidArgumentException('El precio debe de ser mayor a 0');
                    }

                    // Aqui hago que se guarden producto y movimiento. Y si no no se guarda ninguno. 
                    $pdo->beginTransaction();
                    $insertar = $pdo->prepare(
                        'INSERT INTO productos (nombre, categoria, subcategoria, color, marca, modelo, ubicacion_fisica, stock, precio) ' .
                        'VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
                    );
                    
                   
                    $insertar->execute([$nombre, $categoria, $subcategoria, $color, $marca, $modelo, $ubicacion, $stock, $precio]); 
                    if ($stock > 0) {
                        $idNuevo = (int) $pdo->lastInsertId(); 
                        $movimiento = $pdo->prepare(
                            'INSERT INTO movimientos_inventario (id_producto, tipo_movimiento, cantidad, fecha_movimiento, observacion) ' .
                            'VALUES (?, ?, ?, CURDATE(), ?)'
                        );
                        
                        $movimiento->execute([$idNuevo, 'Reabastecido', $stock, 'Stock inicial']);
                    }
                    
                    $pdo->commit();
                    $_SESSION['mensaje'] = "El producto $nombre se registró correctamente.";
                    break;

                case 'reabastecer_stock':
                    $idProducto = filter_var($entrada['productoStock'] ?? '', FILTER_VALIDATE_INT, [
                        'options' => ['min_range' => 1],
                    ]);
                    $cantidad = filter_var($entrada['cantidadStock'] ?? '', FILTER_VALIDATE_INT, [
                        'options' => ['min_range' => 1, 'max_range' => 100000],
                    ]);
                    $fechaTexto = leerTexto($entrada, 'fechaStock');
                    $modoPrueba = isset($entrada['modoPruebaLunes']); 

                    if ($idProducto === false) {
                        throw new InvalidArgumentException('Selecciona un producto válido.');
                    }
                    if ($cantidad === false) {
                        throw new InvalidArgumentException('La cantidad debe ser un entero entre 1 y 100000.');
                    }

                    // Convertimos el texto a fecha y confirmamos que sea una fecha real.
                    $fecha = DateTime::createFromFormat('Y-m-d', $fechaTexto);
                    if ($fecha === false || $fecha->format('Y-m-d') !== $fechaTexto) {
                        throw new InvalidArgumentException('La fecha de reposición es inválida.');
                    }

                
                    // La regla se revisa con el día de HOY, no con la fecha escrita.
                    $hoy = date('Y-m-d');
                    if ($fechaTexto !== $hoy) {
                        throw new InvalidArgumentException("La fecha de reposición debe ser la de hoy ($hoy).");
                    }
                    if (date('N') !== '1' && !$modoPrueba) {
                        throw new InvalidArgumentException('El stock solo se puede reponer los lunes.');
                    }

                    // Confirmamos que el producto exista y traemos su nombre.
                    $buscar = $pdo->prepare('SELECT nombre FROM productos WHERE id_producto = ?');
                    $buscar->execute([$idProducto]);
                    $nombreProducto = $buscar->fetchColumn(); // devuelve false si no hay fila
                    if ($nombreProducto === false) {
                        throw new InvalidArgumentException('El producto seleccionado ya no existe.');
                    }

                    // Transacción: sumar el stock y registrar el movimiento van juntos.
                    $pdo->beginTransaction();
                    $sumar = $pdo->prepare('UPDATE productos SET stock = stock + ? WHERE id_producto = ?');
                    $sumar->execute([$cantidad, $idProducto]);

                    $movimiento = $pdo->prepare(
                        'INSERT INTO movimientos_inventario (id_producto, tipo_movimiento, cantidad, fecha_movimiento, observacion) ' .
                        'VALUES (?, ?, ?, ?, ?)'
                    );
                    $movimiento->execute([
                        $idProducto, 'Reabastecido', $cantidad, $fechaTexto,
                        $modoPrueba ? 'Reposición en modo prueba' : 'Reposición semanal',
                    ]);

                    // Las reparaciones que esperaban este repuesto salen de 'Sin Stock'.
                    $liberar = $pdo->prepare(
                        "UPDATE reparaciones r " .
                        "JOIN detalle_reparacion_repuestos d ON d.id_reparacion = r.id_reparacion " .
                        "JOIN productos p ON p.id_producto = d.id_producto " .
                        "SET r.estado = 'Cotizada' " .
                        "WHERE r.estado = 'Sin Stock' AND d.id_producto = ? AND p.stock >= d.cantidad"
                    );
                    $liberar->execute([$idProducto]);
                    $liberadas = $liberar->rowCount();


                    $pdo->commit();

                    $_SESSION['mensaje'] = "Se agregaron $cantidad unidades a $nombreProducto.";
                    if ($liberadas > 0) {
                        $_SESSION['mensaje'] .= " $liberadas reparación(es) salieron de Sin Stock y ya pueden iniciarse.";
                    }
                    break;        

                    case 'asignar_tecnico':
                    // Los nombres idReparacion y tecnicoAsignado.
                    $idReparacion = filter_var($entrada['idReparacion'] ?? '', FILTER_VALIDATE_INT, [
                        'options' => ['min_range' => 1],
                    ]);
                    $idTecnico = filter_var($entrada['tecnicoAsignado'] ?? '', FILTER_VALIDATE_INT, [
                        'options' => ['min_range' => 1],
                    ]);
                    if ($idReparacion === false) {
                        throw new InvalidArgumentException('El identificador de la solicitud es inválido.');
                    }
                    if ($idTecnico === false) {
                        throw new InvalidArgumentException('Selecciona un técnico válido.');
                    }

                    // El técnico debe existir Y estar activo (activo = 1).
                    $revisar = $pdo->prepare('SELECT COUNT(*) FROM tecnicos WHERE id_tecnico = ? AND activo = 1');
                    $revisar->execute([$idTecnico]);
                    if ((int) $revisar->fetchColumn() === 0) {
                        throw new InvalidArgumentException('El técnico no existe o está dado de baja.');
                    }

                    // Solo se asigna si la solicitud sigue en estado 'Solicitada'.
                    // Así, si otra persona ya la procesó, no se pisa su cambio.
                    $asignar = $pdo->prepare(
                        "UPDATE reparaciones SET id_tecnico = ?, estado = 'Asignada' " .
                        "WHERE id_reparacion = ? AND estado = 'Solicitada'"
                    );
                    $asignar->execute([$idTecnico, $idReparacion]);

                    $_SESSION['mensaje'] = $asignar->rowCount() === 1
                        ? "La solicitud $idReparacion fue asignada al técnico."
                        : 'La solicitud ya no está pendiente.';
                    break;

                case 'eliminar_solicitud':
                    $idReparacion = filter_var($entrada['idReparacion'] ?? '', FILTER_VALIDATE_INT, [
                        'options' => ['min_range' => 1],
                    ]);
                    if ($idReparacion === false) {
                        throw new InvalidArgumentException('El identificador de la solicitud es inválido.');
                    }

                    // Solo se pueden eliminar solicitudes que aún no se han aceptado.
                    $eliminar = $pdo->prepare(
                        "DELETE FROM reparaciones WHERE id_reparacion = ? AND estado = 'Solicitada'"
                    );
                    $eliminar->execute([$idReparacion]);

                    $_SESSION['mensaje'] = $eliminar->rowCount() === 1
                        ? 'Solicitud eliminada correctamente.'
                        : 'La solicitud ya no existe o ya fue aceptada.';
                    break;
                           
                
                case 'marcar_entregado':
                    $idReparacion = filter_var($entrada['idReparacion'] ?? '', FILTER_VALIDATE_INT, [
                        'options' => ['min_range' => 1],
                    ]);
                    if ($idReparacion === false) {
                        throw new InvalidArgumentException('El identificador de la reparación es inválido.');
                    }

                    // Solo se puede entregar un equipo que ya está 'Reparado'.
                    // CURDATE() guarda la fecha de hoy como fecha de entrega.
                    $entregar = $pdo->prepare(
                        "UPDATE reparaciones SET estado = 'Entregado', fecha_entrega = CURDATE() " .
                        "WHERE id_reparacion = ? AND estado = 'Reparado'"
                    );
                    $entregar->execute([$idReparacion]);

                    $_SESSION['mensaje'] = $entregar->rowCount() === 1
                        ? "La reparación $idReparacion se marcó como entregada."
                        : 'La reparación no está en estado Reparado.';
                    break;

                case 'entregar_telefono':
                    $idReparacion = filter_var($entrada['idReparacion'] ?? '', FILTER_VALIDATE_INT, [
                        'options' => ['min_range' => 1],
                    ]);
                    if ($idReparacion === false) {
                        throw new InvalidArgumentException('El identificador de la reparación es inválido.');
                    }

                    // La entrega se cierra guardando la fecha de entrega del teléfono nuevo.
                    // El estado sigue siendo 'Teléfono Aceptado'. Al tener fecha de entrega,
                    // el precio del teléfono nuevo se suma a la ganancia como una venta (ver $resumen).
                    $entregar = $pdo->prepare(
                        "UPDATE reparaciones SET fecha_entrega = CURDATE() " .
                        "WHERE id_reparacion = ? AND estado = 'Teléfono Aceptado' AND fecha_entrega IS NULL"
                    );
                    $entregar->execute([$idReparacion]);

                    $_SESSION['mensaje'] = $entregar->rowCount() === 1
                        ? "El teléfono nuevo de la reparación $idReparacion se marcó como entregado."
                        : 'La reparación no tiene un cambio pendiente de entrega.';
                    break;

                case 'eliminar_reparacion':
                    $idReparacion = filter_var($entrada['idReparacion'] ?? '', FILTER_VALIDATE_INT, [
                        'options' => ['min_range' => 1],
                    ]);
                    if ($idReparacion === false) {
                        throw new InvalidArgumentException('El identificador de la reparación es inválido.');
                    }

                    // No se eliminan las ya entregadas: quedan como historial
                    // (y servirán para calcular la ganancia).
                    // Primero se borra el detalle de repuestos (si no, la llave foránea lo impide)
                    // y después la reparación. Van juntos: o se borran ambos o ninguno.
                    $pdo->beginTransaction();

                    $borrarDetalle = $pdo->prepare(
                        'DELETE FROM detalle_reparacion_repuestos WHERE id_reparacion IN ' .
                        "(SELECT id_reparacion FROM reparaciones WHERE id_reparacion = ? AND estado NOT IN ('Entregado', 'Teléfono Aceptado'))"
                    );
                    $borrarDetalle->execute([$idReparacion]);

                    $eliminar = $pdo->prepare(
                        "DELETE FROM reparaciones WHERE id_reparacion = ? AND estado NOT IN ('Entregado', 'Teléfono Aceptado')"
                    );
                    $eliminar->execute([$idReparacion]);

                    $pdo->commit();

                    $_SESSION['mensaje'] = $eliminar->rowCount() === 1
                        ? 'Reparación eliminada correctamente.'
                        : 'La reparación no existe o ya no se puede eliminar.';
                    break;

                    default:
                        throw new InvalidArgumentException('Acción no valida');
                    }
            header('Location: index.php', true, 303);
            exit;

        
        }catch (InvalidArgumentException $exception){
            if ($pdo->inTransaction()) {
                $pdo->rollBack(); // Deshace lo que se alcanzó a guardar
            }
            http_response_code(422); // Aqui muestro el mensaje de error
            $error = $exception-> getMessage();
        }

    }

    $clientes = $pdo->query(
        'SELECT c.id_cliente, c.nombre, c.apellido, c.cedula, c.telefono, ' .
        'COUNT(r.id_reparacion) AS ordenes_registradas, ' .
        "COALESCE(SUM(r.estado = 'Cancelada'), 0) AS ordenes_canceladas " .
        'FROM clientes c ' .
        'LEFT JOIN reparaciones r ON r.id_cliente = c.id_cliente ' .
        'GROUP BY c.id_cliente ORDER BY c.id_cliente'
    )->fetchAll();

    $tecnicos = $pdo->query(
        'SELECT t.id_tecnico, t.nombre, t.apellido, t.cedula, t.telefono, t.especialidad, t.activo, ' .
        "COALESCE(SUM(r.estado IN ('Reparado', 'Entregado') OR (r.estado = 'Teléfono Aceptado' AND r.fecha_entrega IS NOT NULL)), 0) AS completas, " .
        "COALESCE(SUM(r.estado IN ('Asignada', 'Sin Stock', 'Cotizada', 'En Reparación') OR (r.estado = 'Teléfono Aceptado' AND r.fecha_entrega IS NULL)), 0) AS pendientes, " .
        "COALESCE(SUM(r.estado = 'Cancelada'), 0) AS canceladas " .
        'FROM tecnicos t ' .
        'LEFT JOIN reparaciones r ON r.id_tecnico = t.id_tecnico ' .
        'GROUP BY t.id_tecnico ORDER BY t.id_tecnico'
    )->fetchAll();


    // Solo aceptamos los dos valores válidos; cualquier otra cosa se ignora.
    $categoriaFiltro = $_GET['categoria'] ?? '';
    if (!in_array($categoriaFiltro, ['Repuesto', 'Telefono'], true)) {
        $categoriaFiltro = '';
    }

    $columnasProducto = 'id_producto, nombre, categoria, subcategoria, color, marca, modelo, ubicacion_fisica, stock, precio';
    if ($categoriaFiltro === '') {
        $productos = $pdo->query("SELECT $columnasProducto FROM productos ORDER BY id_producto")
        ->fetchAll();
    } else {
        $consulta = $pdo->prepare("SELECT $columnasProducto FROM productos WHERE categoria = ? ORDER BY id_producto");
        $consulta->execute([$categoriaFiltro]);
        $productos = $consulta->fetchAll();
    }

    // Mostrar todos los productos
    $todosProductos = $pdo->query(
        'SELECT id_producto, nombre, stock FROM productos ORDER BY nombre'
    )->fetchAll();

    // Muestro 5 ultimos movimientos recientes. 
    $movimientos = $pdo->query(
        'SELECT m.id_movimiento, m.id_producto, p.nombre, m.tipo_movimiento, m.cantidad, ' .
        'm.fecha_movimiento, m.observacion ' .
        'FROM movimientos_inventario m ' .
        'JOIN productos p ON p.id_producto = m.id_producto ' .
        'ORDER BY m.id_movimiento DESC LIMIT 5'
    )->fetchAll();

    // Solicitudes pendientes, con el nombre del cliente (JOIN con clientes).
    $solicitudes = $pdo->query(
        'SELECT r.id_reparacion, c.nombre, c.apellido, r.marca_telefono, ' .
        'r.modelo_telefono_cliente, r.color_telefono, r.accesorios_incluidos, ' .
        'r.falla_reportada, r.fecha_ingreso ' .
        'FROM reparaciones r ' .
        'JOIN clientes c ON c.id_cliente = r.id_cliente ' .
        "WHERE r.estado = 'Solicitada' " .
        'ORDER BY r.id_reparacion'
    )->fetchAll();

    // Del arreglo $tecnicos que ya cargamos, nos quedamos solo con los activos.
    $tecnicosActivos = array_filter(
        $tecnicos,
        static fn(array $tecnico): bool => (int) $tecnico['activo'] === 1
    );     
    
     $estadoFiltro = $_GET['estado'] ?? '';
    if (!in_array($estadoFiltro, $estadosValidos, true)) {
        $estadoFiltro = '';
    }
    $tecnicoFiltro = filter_var($_GET['tecnico'] ?? '', FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1],
    ]);
    if ($tecnicoFiltro === false) {
        $tecnicoFiltro = 0;
    }

    // 2) Armamos el WHERE solo con los filtros que el usuario eligió.
    //    Las condiciones usan ? y los valores van aparte, en $parametros.
    $condiciones = [];
    $parametros = [];
    if ($estadoFiltro !== '') {
        $condiciones[] = 'r.estado = ?';
        $parametros[] = $estadoFiltro;
    }
    if ($tecnicoFiltro > 0) {
        $condiciones[] = 'r.id_tecnico = ?';
        $parametros[] = $tecnicoFiltro;
    }
    // implode une las condiciones con AND. Si no hay ninguna, no hay WHERE.
    $where = $condiciones ? 'WHERE ' . implode(' AND ', $condiciones) : '';

    // 3) Consulta principal. Los repuestos van en una subconsulta que los junta
    //    en un solo texto (GROUP_CONCAT), para no repetir la fila de la reparación.
    $consulta = $pdo->prepare(
        'SELECT r.id_reparacion, c.nombre, c.apellido, r.marca_telefono, ' .
        'r.modelo_telefono_cliente, r.color_telefono, r.falla_reportada, ' .
        't.nombre AS tecnico_nombre, t.apellido AS tecnico_apellido, ' .
        'r.nota_tecnica, r.aplica_oferta_telefono, r.decision_cliente, r.estado, ' .
        'r.fecha_ingreso, r.duracion_dias, r.fecha_fin_reparacion, r.fecha_entrega, ' .
        // Teléfono entregado: el costo mostrado es el precio del teléfono nuevo (venta), no la cotización.
        "CASE WHEN r.estado = 'Teléfono Aceptado' AND r.fecha_entrega IS NOT NULL " .
        "THEN COALESCE((SELECT pt.precio FROM productos pt WHERE pt.id_producto = r.id_telefono_ofrecido), r.costo_reparacion) " .
        'ELSE r.costo_reparacion END AS costo_reparacion, ' .
        "(SELECT GROUP_CONCAT(CONCAT(p.nombre, ' x', d.cantidad) SEPARATOR ', ') " .
        'FROM detalle_reparacion_repuestos d ' .
        'JOIN productos p ON p.id_producto = d.id_producto ' .
        'WHERE d.id_reparacion = r.id_reparacion) AS repuestos ' .
        'FROM reparaciones r ' .
        'JOIN clientes c ON c.id_cliente = r.id_cliente ' .
        'LEFT JOIN tecnicos t ON t.id_tecnico = r.id_tecnico ' .
        $where . ' ORDER BY r.id_reparacion DESC'
    );
    $consulta->execute($parametros);
    $reparaciones = $consulta->fetchAll();

    $resumen = $pdo->query(
    'SELECT ' .
    "COALESCE(SUM(estado IN ('Asignada', 'Sin Stock', 'Cotizada', 'En Reparación', 'Reparado') OR (estado = 'Teléfono Aceptado' AND fecha_entrega IS NULL)), 0) AS activas, " .
    "COALESCE(SUM(estado = 'Sin Stock' AND id_tecnico IS NOT NULL), 0) AS sin_stock, " .
    "COALESCE(SUM(CASE WHEN estado = 'Entregado' THEN costo_reparacion - COALESCE((SELECT SUM(d.subtotal) FROM detalle_reparacion_repuestos d WHERE d.id_reparacion = reparaciones.id_reparacion), 0) ELSE 0 END), 0) + " .
    "COALESCE(SUM(CASE WHEN estado = 'Teléfono Aceptado' AND fecha_entrega IS NOT NULL THEN (SELECT p.precio FROM productos p WHERE p.id_producto = reparaciones.id_telefono_ofrecido) ELSE 0 END), 0) AS ganancia " .
    'FROM reparaciones'
)->fetch();

} catch (PDOException $exception) {
    // Guardamos el error en log y aquí muestro el mensaje de error
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    http_response_code(500);
    error_log($exception->getMessage());
    $error = 'Falla en la consulta a la base de datos.';
}

// [Aquí cuento los clientes para mostrar en el resumen]
$totaldeClientes = count($clientes);
    // Muestro los productos que tiene bajo stock
$productosStockBajo = count(array_filter(
    $todosProductos,
    static fn(array $producto): bool => (int) $producto['stock'] <= $limiteStockBajo
));

$confirmables = [
    'eliminar_cliente'       => ['pregunta' => '¿Eliminar este cliente?',                  'boton' => 'Sí, eliminar', 'campo' => 'idCliente'],
    'cambiar_estado_tecnico' => ['pregunta' => '¿Desea cambiar el estado del técnico?',    'boton' => 'Sí, cambiar',  'campo' => 'id'],
    'eliminar_solicitud'     => ['pregunta' => '¿Eliminar esta solicitud?',                'boton' => 'Sí, eliminar', 'campo' => 'idReparacion'],
    'entregar_telefono'       => ['pregunta' => '¿Marcar el teléfono nuevo como entregado?', 'boton' => 'Sí, entregar', 'campo' => 'idReparacion'],
    'eliminar_reparacion'    => ['pregunta' => '¿Eliminar esta reparación?',               'boton' => 'Sí, eliminar', 'campo' => 'idReparacion'],
];

// Leemos de la URL qué acción se quiere confirmar y sobre qué id.
$confirmacion = null;
$accionPedida = $_GET['confirmar'] ?? '';
$idPedido = filter_var($_GET['id'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

// Solo aceptamos acciones de la lista y un id entero válido.
if (is_string($accionPedida) && isset($confirmables[$accionPedida]) && $idPedido !== false) {
    $confirmacion = $confirmables[$accionPedida] + ['accion' => $accionPedida, 'id' => $idPedido];
}

// Si hay un error o un mensaje pendiente, ese se muestra primero.
if ($error !== '' || $mensaje !== '') {
    $confirmacion = null;
}


?>





<!DOCTYPE html>
<html lang="es">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>FIXTECH - Panel de Administrador</title>
        <link rel="stylesheet" href="css/estilos.css">
    </head>
    <body>
        <header>
            <h1>Panel de Administrador</h1>
            <nav>
                <a href="index.php">Administrador</a>
                <a href="php/tecnico.php">Técnico</a>
                <a href="php/cliente.php">Cliente</a>
            </nav>
        </header>

        <main>
            <?php if ($error !== '' || $mensaje !== '' || $confirmacion !== null || $esLunes): ?>
                <dialog id="popup" open>
                    <?php if ($error !== ''): ?>
                        <h3>Atención</h3>
                        <p role="alert"><?= escapar($error) ?></p>
                    <?php elseif ($mensaje !== ''): ?>
                        <h3>Aviso</h3>
                        <p role="status"><?= escapar($mensaje) ?></p>
                    <?php elseif ($confirmacion !== null): ?>
                        <h3>Confirmar acción</h3>
                        <p role="status"><?= escapar($confirmacion['pregunta']) ?> (n.º <?= (int) $confirmacion['id'] ?>)</p>

                        <?php // "Sí": envía el POST con token, igual que antes. ?>
                        <form action="index.php" method="post">
                            <input type="hidden" name="token" value="<?= escapar($_SESSION['token']) ?>">
                            <input type="hidden" name="accion" value="<?= escapar($confirmacion['accion']) ?>">
                            <input type="hidden" name="<?= escapar($confirmacion['campo']) ?>" value="<?= (int) $confirmacion['id'] ?>">
                            <button type="submit"><?= escapar($confirmacion['boton']) ?></button>
                        </form>

                        <?php // "Cancelar": vuelve a index.php sin parámetros, la página queda limpia. ?>
                        <form action="index.php" method="get">
                            <button type="submit">Cancelar</button>
                        </form>
                    <?php else: ?>
                        <h3>Reposición de lunes</h3>
                        <p role="status">Hoy es lunes: llegó repuesto nuevo. Ingresa el nuevo stock en la sección «Reabastecimiento de Stock».</p>
                    <?php endif; ?>

                    <?php // El botón "Cerrar" solo va en los avisos, no en la confirmación. ?>
                    <?php if ($confirmacion === null): ?>
                        <form method="dialog">
                            <button type="submit">Cerrar</button>
                        </form>
                    <?php endif; ?>
                </dialog>
            <?php endif; ?>


            <section>
                <h2>Resumen rápido</h2>
                <div>
                    <h3>Órdenes activas</h3>
                    <p id="resumenOrdenesActivas"><?= (int) $resumen['activas'] ?></p>
                </div>
                <div>
                    <h3>Equipos sin stock de repuesto</h3>
                    <p id="resumenSinStock"><?= (int) $resumen['sin_stock'] ?></p>
                </div>
                <div>
                    <h3>Productos con stock bajo</h3>
                    <p id="resumenStockBajo"><?= $productosStockBajo ?></p>
                </div>
                <div>
                    <h3>Cantidad de clientes</h3>
                    <p id="resumenClientes"><?= $totaldeClientes ?></p>
                </div>
                <div>
                    <h3>Ganancia total</h3>
                    <p id="resumenGanancia">$<?= escapar(number_format((float) $resumen['ganancia'], 2)) ?></p>
                </div>
            </section>

            <section>
                <h2>Registrar Cliente</h2>
                <form action="index.php" method="post">
                    <!-- Mi token de sesion -->
                    <input type="hidden" name="token" value="<?= escapar($_SESSION['token']) ?>">
                     <!-- Identificaor de sesion -->
                    <input type="hidden" name="accion" value="registrar_cliente">
                    <div>
                        <label for="NombreCl">Nombres:</label>
                        <input type="text" id="NombreCl" name="NombreCliente" maxlength="80" placeholder="Ej. Juan Carlos" pattern="[A-Za-zÁÉÍÓÚáéíóúÜüÑñ ]+" title="Solo se permiten letras y espacios." required>
                    </div>

                    <div>
                        <label for="ApellidoCl">Apellidos:</label>
                        <input type="text" id="ApellidoCl" name="ApellidoCliente" maxlength="80" placeholder="Ej. Pérez López" pattern="[A-Za-zÁÉÍÓÚáéíóúÜüÑñ ]+" title="Solo se permiten letras y espacios." required>
                    </div>

                    <div>
                        <label for="CedulaCl">Cédula:</label>
                        <input type="text" id="CedulaCl" name="CedulaCliente" maxlength="10" placeholder="Ej. 0951123251" pattern="[0-9]{10}" title="Debe contener exactamente 10 dígitos numéricos." inputmode="numeric" required>
                    </div>

                    <div>
                        <label for="TelefonoCl">Número de Teléfono:</label>
                        <input type="text" id="TelefonoCl" name="TelefonoCliente" maxlength="10" placeholder="Ej. 0987654321" pattern="[0-9]{10}" title="Debe contener exactamente 10 dígitos numéricos." inputmode="numeric" required>
                    </div>
                    <button type="submit">Registrar Cliente</button>
                </form>
            </section>

            <section>
                <h2>Listado de Clientes</h2>
                <table>
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Nombres</th>
                            <th>Apellidos</th>
                            <th>Cédula</th>
                            <th>Número de teléfono</th>
                            <th>Órdenes registradas</th>
                            <th>Órdenes canceladas</th>
                            <th>Acciones</th>
                        </tr>
                    </thead>

                    <tbody id="tablaClientes">
                        <?php if (!$clientes && $error === ''): ?>
                            <tr> <td colspan="8"> Todavia no hay clientes en el sistema. </td> </tr>
                        <?php endif; ?>     
                        <?php foreach ($clientes as $cliente): ?>
                            <tr>
                                <td><?= (int) ($cliente['id_cliente']) ?></td>
                                <td><?= escapar($cliente['nombre']) ?></td>
                                <td><?= escapar($cliente['apellido']) ?></td>
                                <td><?= escapar($cliente['cedula']) ?></td>
                                <td><?= escapar($cliente['telefono']) ?></td>
                                <td><?= (int) ($cliente['ordenes_registradas']) ?></td>
                                <td><?= (int) ($cliente['ordenes_canceladas']) ?></td>
                                <td>
                                    <?php // Solo se puede eliminar un cliente que no tiene reparaciones. ?>
                                    <?php if ((int) $cliente['ordenes_registradas'] === 0): ?>
                                        <form action="index.php" method="get">
                                        <input type="hidden" name="confirmar" value="eliminar_cliente">
                                        <input type="hidden" name="id" value="<?= (int) $cliente['id_cliente'] ?>">
                                        <button type="submit">Eliminar</button>
                                    </form>
                                    <?php else: ?>
                                        -
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </section>

            <section>
                <h2>Registrar Técnico</h2>
                <form action="index.php" method="post">

                    <input type="hidden" name="token" value="<?= escapar($_SESSION['token']) ?>">
                    <input type="hidden" name="accion" value="registrar_tecnico">
                    
                    <div>
                        <label for="nombreTec">Nombre:</label>
                        <input type="text" id="nombreTec" name="nombreTec" maxlength="80" placeholder="Ej. Ana María" pattern="[A-Za-zÁÉÍÓÚáéíóúÜüÑñ ]+" title="Solo se permiten letras y espacios." required>
                    </div>

                    <div>
                        <label for="apellidoTec">Apellido:</label>
                        <input type="text" id="apellidoTec" name="apellidoTec" maxlength="80" placeholder="Ej. Gómez Ruiz" pattern="[A-Za-zÁÉÍÓÚáéíóúÜüÑñ ]+" title="Solo se permiten letras y espacios." required>
                    </div>

                    <div>
                        <label for="cedulaTec">Cédula:</label>
                        <input type="text" id="cedulaTec" name="cedulaTec" maxlength="10" placeholder="Ej. 0912345678" pattern="[0-9]{10}" title="Debe contener exactamente 10 dígitos numéricos." inputmode="numeric" required>
                    </div>

                    <div>
                        <label for="TelefonoTec">Número de Teléfono:</label>
                        <input type="text" id="TelefonoTec" name="TelefonoTec" maxlength="10" placeholder="Ej. 0987654321" pattern="[0-9]{10}" title="Debe contener exactamente 10 dígitos numéricos." inputmode="numeric" required>
                    </div>

                    <div>
                        <label for="especialTec">Especialidad:</label>
                        <input type="text" id="especialTec" name="especialTec" maxlength="100" placeholder="Ej. Pantalla y Batería" pattern="[A-Za-zÁÉÍÓÚáéíóúÜüÑñ ,]+" title="Solo se permiten letras, espacios y coma." required>
                    </div>

                    <button type="submit">Registrar Técnico</button>
                </form>
            </section>

            <section>
                <h2>Listado de Técnicos</h2>
                <table>
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Nombres</th>
                            <th>Apellidos</th>
                            <th>Cédula</th>
                            <th>Teléfono</th>
                            <th>Especialidad</th>
                            <th>Estado (activo)</th>
                            <th>Reparaciones completas</th>
                            <th>Reparaciones pendientes</th>
                            <th>Reparaciones canceladas</th>
                            <th>Acciones</th>
                        </tr>
                    </thead>
                    <tbody id="tablaTecnicos">
                        <?php if (!$tecnicos && $error === ''): ?>
                            <tr><td colspan="11"> Todavía no hay técnicos registrados..</td> </tr>
                        <?php endif; ?>
                        <?php foreach ($tecnicos as $tecnico): ?>
                            <tr>
                                <td><?= (int) $tecnico['id_tecnico'] ?></td>
                                <td><?= escapar($tecnico['nombre']) ?></td>
                                <td><?= escapar($tecnico['apellido']) ?></td>
                                <td><?= escapar($tecnico['cedula']) ?></td>
                                <td><?= escapar($tecnico['telefono']) ?></td>
                                <td><?= escapar($tecnico['especialidad']) ?></td>
                                <td><?= (int) $tecnico['activo'] === 1 ? 'Activo' : 'Inactivo' ?></td>
                                <td><?= (int) $tecnico['completas'] ?></td>
                                <td><?= (int) $tecnico['pendientes'] ?></td>
                                <td><?= (int) $tecnico['canceladas'] ?></td>
                                <td>
                                    <form action="index.php" method="get">
                                        <input type="hidden" name="confirmar" value="cambiar_estado_tecnico">
                                        <input type="hidden" name="id" value="<?= (int) $tecnico['id_tecnico'] ?>">
                                        <button type="submit"><?= (int) $tecnico['activo'] === 1 ? 'Dar de baja' : 'Activar' ?></button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </section>


            <section>
                <h2>Solicitudes de Reparación</h2>
                <table>
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Cliente</th>
                            <th>Marca</th>
                            <th>Modelo</th>
                            <th>Color</th>
                            <th>Accesorios</th>
                            <th>Falla reportada</th>
                            <th>Fecha de ingreso</th>
                            <th>Asignar técnico</th>
                            <th>Acciones</th>
                        </tr>
                    </thead>
                    <tbody id="tablaReparaciones">
                        <?php if (!$solicitudes && $error === ''): ?>
                            <tr><td colspan="10">No hay solicitudes pendientes de revisión.</td></tr>
                        <?php endif; ?>
                        <?php foreach ($solicitudes as $solicitud): ?>
                            <tr>
                                <td><?= (int) $solicitud['id_reparacion'] ?></td>
                                <td><?= escapar($solicitud['nombre'] . ' ' . $solicitud['apellido']) ?></td>
                                <td><?= escapar($solicitud['marca_telefono']) ?></td>
                                <td><?= escapar($solicitud['modelo_telefono_cliente']) ?></td>
                                <td><?= escapar($solicitud['color_telefono']) ?></td>
                                <td><?= escapar((string) $solicitud['accesorios_incluidos']) ?></td>
                                <td><?= escapar($solicitud['falla_reportada']) ?></td>
                                <td><?= escapar($solicitud['fecha_ingreso']) ?></td>
                                <td>
                                    <form action="index.php" method="post">
                                        <input type="hidden" name="token" value="<?= escapar($_SESSION['token']) ?>">
                                        <input type="hidden" name="accion" value="asignar_tecnico">
                                        <input type="hidden" name="idReparacion" value="<?= (int) $solicitud['id_reparacion'] ?>">
                                        <select name="tecnicoAsignado" required>
                                            <option value="">Selecciona técnico</option>
                                            <?php foreach ($tecnicosActivos as $tecnico): ?>
                                                <option value="<?= (int) $tecnico['id_tecnico'] ?>">
                                                    <?= escapar($tecnico['nombre'] . ' ' . $tecnico['apellido']) ?> - <?= escapar($tecnico['especialidad']) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                        <button type="submit">Asignar y aceptar</button>
                                    </form>
                                </td>
                                <td>
                                    <form action="index.php" method="get">
                                        <input type="hidden" name="confirmar" value="eliminar_solicitud">
                                        <input type="hidden" name="id" value="<?= (int) $solicitud['id_reparacion'] ?>">
                                        <button type="submit">Eliminar</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </section>

            <section>
                <h2>Agregar nuevo producto</h2>
                <form action="index.php" method="post">

                    <input type="hidden" name="token" value="<?= escapar($_SESSION['token']) ?>">
                    <input type="hidden" name="accion" value="registrar_producto">       
                    <div>
                        <label for="nombreProd">Nombre del producto:</label>
                        <input type="text" id="nombreProd" name="nombreProd" maxlength="120" placeholder="Ej. Pantalla OLED iPhone 13" pattern="[A-Za-zÁÉÍÓÚáéíóúÜüÑñ0-9 ]+" title="Solo letras, números y espacios." required>
                    </div>

                    <div>
                        <label for="categoriaProd">Categoría:</label>
                        <select id="categoriaProd" name="categoriaProd" required>
                            <option value="">Selecciona categoría</option>
                            <option value="Repuesto">Repuesto</option>
                            <option value="Telefono">Teléfono</option>
                        </select>
                    </div>

                    <div>
                        <label for="subcategoriaProd">Subcategoría:</label>
                        <input type="text" id="subcategoriaProd" maxlength="80" name="subcategoriaProd" placeholder="Ej. Pantalla" pattern="[A-Za-zÁÉÍÓÚáéíóúÜüÑñ]+" title="Solo letras, sin números, espacios ni caracteres especiales." required>
                    </div>

                    <div>
                        <label for="MarcaProd">Marca:</label>
                        <input type="text" maxlength="60" id="MarcaProd" name="MarcaProd" placeholder="Ej. Apple" pattern="[A-Za-zÁÉÍÓÚáéíóúÜüÑñ0-9 ]+" title="Solo letras, números y espacios." required>
                    </div>

                    <div>
                        <label for="modeloProd">Modelo compatible:</label>
                        <input type="text" maxlength="100" id="modeloProd" name="modeloProd" placeholder="Ej. iPhone 13" pattern="[A-Za-zÁÉÍÓÚáéíóúÜüÑñ0-9 ]+" title="Solo letras, números y espacios." required>
                    </div>

                    <div>
                        <label for="colorProd">Color:</label>
                        <input type="text" id="colorProd" name="colorProd" maxlength="40" placeholder="Ej. Azul Marino" pattern="[A-Za-zÁÉÍÓÚáéíóúÜüÑñ ]+" title="Solo letras y espacios." required>
                    </div>

                    <div>
                        <label for="ubicacionProd">Ubicación física:</label>
                        <input type="text" id="ubicacionProd" name="ubicacionProd" placeholder="Ej. Vitrina A2" maxlength="100" pattern="[A-Za-zÁÉÍÓÚáéíóúÜüÑñ0-9 ]+" title="Solo letras, números y espacios." required>
                    </div>

                    <div>
                        <label for="stockProd">Stock inicial:</label>
                        <input type="number" id="stockProd" name="stockProd" min="0" placeholder="Ej. 5" max="100000" step="1" required>
                    </div>

                    <div>
                        <label for="precioProd">Precio:</label>
                        <input type="number" id="precioProd" name="precioProd" placeholder=" Ej. 25,04" min="0.01" max="99999999.99" step="0.01" required>
                    </div>

                    <button type="submit">Guardar producto</button>
                </form>
            </section>

            <section>
                <h2>Reabastecimiento de Stock</h2>
                <form action="index.php" method="post">

                    <input type="hidden" name="token" value="<?= escapar($_SESSION['token']) ?>">
                    <input type="hidden" name="accion" value="reabastecer_stock">
                                                    
                    <div>
                        <label for="productoStock">Producto:</label>
                        <select id="productoStock" name="productoStock" required>
                            <option value="">Selecciona un producto</option>
                            <?php foreach ($todosProductos as $producto): ?>
                                <option value="<?= (int) $producto['id_producto'] ?>">
                                    <?= escapar($producto['nombre']) ?> (stock: <?= (int) $producto['stock'] ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div>
                        <label for="cantidadStock">Cantidad a agregar:</label>
                        <input type="number" id="cantidadStock" name="cantidadStock" min="1" max="100000" step="1" placeholder="Ej. 10" required>
                    </div>

                    <div>
                        <label for="fechaStock">Fecha de reposición:</label>
                        <input type="date" id="fechaStock" name="fechaStock" value="<?= date('Y-m-d') ?>" readonly required>
                    </div>

                    <!-- SOLO PRUEBAS: eliminar en producción -->
                    <div>
                        <label for="modoPruebaLunes">
                            <input type="checkbox" id="modoPruebaLunes" name="modoPruebaLunes" value="1">
                            Modo prueba (permitir reposición en día distinto a lunes)
                        </label>
                    </div>

                    <button type="submit">Actualizar stock</button>
                </form>
            </section>

            <section>
                <h2>Movimientos de Inventario</h2>
                <table>
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>ID producto</th>
                            <th>Nombre de producto</th>
                            <th>Tipo de movimiento</th>
                            <th>Cantidad</th>
                            <th>Fecha de movimiento</th>
                            <th>Observación</th>
                        </tr>
                    </thead>
                    <tbody id="tablaMovimientos">
                        <?php if (!$movimientos && $error === ''): ?>
                            <tr><td colspan="7">Todavía no hay movimientos de inventario.</td></tr>
                        <?php endif; ?>
                        <?php foreach ($movimientos as $movimiento): ?>
                            <tr>
                                <td><?= (int) $movimiento['id_movimiento'] ?></td>
                                <td><?= (int) $movimiento['id_producto'] ?></td>
                                <td><?= escapar($movimiento['nombre']) ?></td>
                                <td><?= escapar($movimiento['tipo_movimiento']) ?></td>
                                <td><?= (int) $movimiento['cantidad'] ?></td>
                                <td><?= escapar($movimiento['fecha_movimiento']) ?></td>
                                <td><?= escapar((string) $movimiento['observacion']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </section>

            <section>
                <h2>Listado de productos</h2>

                <!-- Filtro por categoría -->
                <form action="index.php" method="get">
                    <label for="filtroCategoria">Categoría:</label>
                    <select id="filtroCategoria" name="categoria">
                        <option value="">Todas</option>
                        <option value="Repuesto" <?= $categoriaFiltro === 'Repuesto' ? 'selected' : '' ?>>Repuesto</option>
                        <option value="Telefono" <?= $categoriaFiltro === 'Telefono' ? 'selected' : '' ?>>Teléfono</option>
                    </select>
                    <button type="submit">Filtrar</button>
                    <a href="index.php">Limpiar filtro</a>
                </form>

                <table>
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Categoría</th>
                            <th>Nombre del producto</th>
                            <th>Subcategoría</th>
                            <th>Marca</th>
                            <th>Modelo</th>
                            <th>Color</th>
                            <th>Stock</th>
                            <th>Ubicación física</th>
                            <th>Precio</th>
                        </tr>
                    </thead>
                    <tbody id="tablaProductos">
                        <?php if (!$productos && $error === ''): ?>
                            <tr><td colspan="10">No hay productos para mostrar.</td></tr>
                        <?php endif; ?>
                        <?php foreach ($productos as $producto): ?>
                            <tr>
                                <td><?= (int) $producto['id_producto'] ?></td>
                                <td><?= escapar($producto['categoria']) ?></td>
                                <td><?= escapar($producto['nombre']) ?></td>
                                <td><?= escapar($producto['subcategoria']) ?></td>
                                <td><?= escapar($producto['marca']) ?></td>
                                <td><?= escapar($producto['modelo']) ?></td>
                                <td><?= escapar($producto['color']) ?></td>
                                <td>
                                    <?= (int) $producto['stock'] ?>
                                    <?= (int) $producto['stock'] <= $limiteStockBajo ? '(Stock bajo)' : '' ?>
                                </td>
                                <td><?= escapar($producto['ubicacion_fisica']) ?></td>
                                <td>$<?= escapar(number_format((float) $producto['precio'], 2)) ?></td>                               
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </section>

            <section>
                <h2>Listado general de reparaciones</h2>

                <!-- Filtros por estado y por técnico asignado -->
                <form action="index.php" method="get">
                    <div>
                        <label for="filtroEstado">Estado:</label>
                        <select id="filtroEstado" name="estado">
                            <option value="">Todos</option>
                            <?php foreach ($estadosValidos as $estado): ?>
                                <option value="<?= escapar($estado) ?>" <?= $estadoFiltro === $estado ? 'selected' : '' ?>>
                                    <?= escapar($estado) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div>
                        <label for="filtroTecnico">Técnico:</label>
                        <select id="filtroTecnico" name="tecnico">
                            <option value="">Todos</option>
                            <?php foreach ($tecnicos as $tecnico): ?>
                                <option value="<?= (int) $tecnico['id_tecnico'] ?>" <?= $tecnicoFiltro === (int) $tecnico['id_tecnico'] ? 'selected' : '' ?>>
                                    <?= escapar($tecnico['nombre'] . ' ' . $tecnico['apellido']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <button type="submit">Filtrar</button>
                    <a href="index.php">Limpiar filtros</a>
                </form>

                <table>
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Cliente</th>
                            <th>Marca</th>
                            <th>Modelo</th>
                            <th>Falla reportada</th>
                            <th>Técnico asignado</th>
                            <th>Nota técnica</th>
                            <th>Teléfono ofrecido</th>
                            <th>Estado</th>
                            <th>Fecha de ingreso</th>
                            <th>Duración (días)</th>
                            <th>Fin de reparación</th>
                            <th>Fecha de entrega</th>
                            <th>Costo</th>
                            <th>Acciones</th>
                        </tr>
                    </thead>
                    <tbody id="tablahistorialReparaciones">
                        <?php if (!$reparaciones && $error === ''): ?>
                            <tr><td colspan="15">No hay reparaciones para mostrar.</td></tr>
                        <?php endif; ?>
                        <?php foreach ($reparaciones as $reparacion): ?>
                            <tr>
                                <td><?= (int) $reparacion['id_reparacion'] ?></td>
                                <td><?= escapar($reparacion['nombre'] . ' ' . $reparacion['apellido']) ?></td>
                                <td><?= escapar($reparacion['marca_telefono']) ?></td>
                                <td><?= escapar($reparacion['modelo_telefono_cliente']) ?></td>
                                <td><?= escapar($reparacion['falla_reportada']) ?></td>
                                <td>
                                    <?= $reparacion['tecnico_nombre'] === null
                                        ? 'Sin asignar'
                                        : escapar($reparacion['tecnico_nombre'] . ' ' . $reparacion['tecnico_apellido']) ?>
                                </td>
                                <td><?= escapar((string) ($reparacion['nota_tecnica'] ?? '-')) ?></td>
                                <td>
                                    <?= (int) $reparacion['aplica_oferta_telefono'] === 1
                                        ? 'Sí aplica'
                                        : 'No aplica' ?>
                                </td>
                                <td><?= escapar($reparacion['estado']) ?></td>
                                <td><?= escapar($reparacion['fecha_ingreso']) ?></td>
                                <td><?= (int) $reparacion['duracion_dias'] ?></td>
                                <td><?= escapar((string) ($reparacion['fecha_fin_reparacion'] ?? '-')) ?></td>
                                <td><?= escapar((string) ($reparacion['fecha_entrega'] ?? '-')) ?></td>
                                <td>$<?= escapar(number_format((float) $reparacion['costo_reparacion'], 2)) ?></td>
                                <td>
                                    <?php // "Marcar entregado" solo aparece cuando el estado es Reparado. ?>
                                    <?php if ($reparacion['estado'] === 'Reparado'): ?>
                                        <form action="index.php" method="post">
                                            <input type="hidden" name="token" value="<?= escapar($_SESSION['token']) ?>">
                                            <input type="hidden" name="accion" value="marcar_entregado">
                                            <input type="hidden" name="idReparacion" value="<?= (int) $reparacion['id_reparacion'] ?>">
                                            <button type="submit">Marcar entregado</button>
                                        </form>
                                    <?php endif; ?>

                                    <?php // "Entregar teléfono nuevo" cierra una oferta de teléfono aceptada que aún no se entregó. ?>
                                    <?php if ($reparacion['estado'] === 'Teléfono Aceptado' && $reparacion['fecha_entrega'] === null): ?>
                                        <form action="index.php" method="get">
                                        <input type="hidden" name="confirmar" value="entregar_telefono">
                                        <input type="hidden" name="id" value="<?= (int) $reparacion['id_reparacion'] ?>">
                                        <button type="submit">Entregar teléfono nuevo</button>
                                    </form>
                                    <?php endif; ?>

                                    <?php // "Eliminar" no aparece en reparaciones terminadas, con teléfono aceptado o entregadas. ?>
                                    <?php if (!in_array($reparacion['estado'], ['Reparado', 'Teléfono Aceptado', 'Entregado'], true)): ?>
                                        <form action="index.php" method="get">
                                        <input type="hidden" name="confirmar" value="eliminar_reparacion">
                                        <input type="hidden" name="id" value="<?= (int) $reparacion['id_reparacion'] ?>">
                                        <button type="submit">Eliminar</button>
                                    </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </section>
        </main>
    </body>
</html>