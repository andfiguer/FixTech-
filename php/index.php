<?php
declare(strict_types=1);

require __DIR__ . '/conexion.php';

session_start();
$_SESSION['token'] ??= bin2hex(random_bytes(32));
$mensaje = $_SESSION['mensaje'] ?? '';
unset($_SESSION['mensaje']);

// Validaciones de consulta si algo falla.
$error = '';
$clientes = [];
$entrada = [];
$tecnico = [];



// Texto especial a un texto aceptado para HTML
function escapar(string $texto): string
{
    return htmlspecialchars($texto, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

try {
    $pdo = conectar();

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $entrada = $_POST; // Guardar los campos de formulario

        try {
            $token = $entrada['token'] ?? null;
            if (!is_string($token) || !hash_equals($_SESSION['token'], $token)) {
                throw new RuntimeException('Recargar la pagina y volver a enviar el formulario');
            }
                // Envio el formulario de registro, se lee y quito espacios.
            switch ($entrada['accion'] ?? ''){
                case 'registrar_cliente':
                    // Aqui regitro el cliente en la BD Nombre,apellido,Cedula y telefono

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
                        throw new InvalidArgumentException('Escribe los nombres con espaciado y sin caracteres espaciales');
                    }
                    if (!preg_match('/\A[\p{L}\p{M} ]{1,80}\z/u', $apellido)) {
                        throw new InvalidArgumentException('Escribe los apellidos con espaciado y sin caracteres espaciales ');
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


                     default:
                        throw new InvalidArgumentException('Acción no valida');

                case 'registrar_tecnico':
                    
                    $nombre = $entrada['nombreTec'] ?? '';
                    $nombre = is_string($nombre) ? trim ($nombre) : '';
                    $apellido = $entrada['apellidoTec'] ?? '';
                    $apellido = is_string($apellido) ? trim ($nombre) : '';
                    $cedula = $entrada['cedulaTec'] ?? '';
                    $cedula = is_string($cedula) ? trim ($cedula): '';
                    $telefono = $entrada['TelefonoTec'] ?? '';
                    $telefono = is_string($telefono) ? trim($telefono) : '';
                    $especialidad = $entrada['especialTec'] ?? '';
                    $especialidad = is_string($especialidad) ? trim($especialidad) : '';
                     
                    if (!preg_match('/\A[\p{L}\p{M} ]{1,80}\z/u', $nombre)) {
                        throw new InvalidArgumentException('Escribe los nombres con espaciado y sin caracteres espaciales');
                    }
                    if (!preg_match('/\A[\p{L}\p{M} ]{1,80}\z/u', $apellido)) {
                        throw new InvalidArgumentException('Escribe los apellidos con espaciado y sin caracteres espaciales');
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
                        'option' => ['min_range' => 1],
                    ]);
                    $cambiar = $pdo->prepare('UPDATE tecnicos SET activo = 1 - activo WHERE id_tecnico = ?');
                    $cambiar->execute([$id]);


                     $_SESSION['mensaje'] = $cambiar->rowCount() === 1  // Investigado: El rowCount es para saber que filas se modifico
                        ? 'Estado del técnico actualizado.'
                        : 'El técnico ya no existe.';
                    break;


            }
            header('Location: index.php', true, 303);
            exit;


        }catch (InvalidArgumentException $exception){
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
        "COALESCE(SUM(r.estado IN ('Reparado', 'Entregado')), 0) AS completas, " .
        "COALESCE(SUM(r.estado IN ('Asignada', 'Sin Stock', 'Cotizada', 'En Reparación', 'Intercambio Aceptado')), 0) AS pendientes, " .
        "COALESCE(SUM(r.estado = 'Cancelada'), 0) AS canceladas " .
        'FROM tecnicos t ' .
        'LEFT JOIN reparaciones r ON r.id_tecnico = t.id_tecnico ' .
        'GROUP BY t.id_tecnico ORDER BY t.id_tecnico'
    )->fetchAll();
    
} catch (PDOException $exception) {
    // Guardamos el error en log y aquí muestro el mensaje de error
    http_response_code(500);
    error_log($exception->getMessage());
    $error = 'Falla en la consulta a la base de datos.';
}

// [Aquí cuento los clientes para mostrar en el resumen]
$totaldeClientes = count($clientes);
?>

<!DOCTYPE html>
<html lang="es">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>FIXTECH - Panel de Administrador</title>
    </head>
    <body>
        <header>
            <h1>Panel de Administrador</h1>
            <nav>
                <a href="index.php">Administrador</a>
                <a href="tecnico.php">Técnico</a>
                <a href="cliente.php">Cliente</a>
            </nav>
        </header>

        <main>
            <?php if ($error !== ''): ?>
                <p role="role"><?= escapar($error) ?></p>
            <?php elseif ($mensaje !== ''): ?>
                <p role="status"><?= escapar($mensaje) ?></p>
            <?php endif; ?>


            <section>
                <h2>Resumen rápido</h2>
                <div>
                    <h3>Órdenes activas</h3>
                    <p id="resumenOrdenesActivas">0</p>
                </div>
                <div>
                    <h3>Equipos sin stock de repuesto</h3>
                    <p id="resumenSinStock">0</p>
                </div>
                <div>
                    <h3>Productos con stock bajo</h3>
                    <p id="resumenStockBajo">0</p>
                </div>
                <div>
                    <h3>Cantidad de clientes</h3>
                    <p id="resumenClientes"><?= $totaldeClientes ?></p>
                </div>
                <div>
                    <h3>Ganancia total</h3>
                    <p id="resumenGanancia">$0.00</p>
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
                                <td></td> <!-- Botón de acción -->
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
                            <tr><td colspan="11"> Todavia no hay ténicos registrados.</td> </tr>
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
                                    <form action="index.php" method="post" onsubmit="return confirm('¿Desea cambiar el estado del técnico?');">
                                        <input type="hidden" name="token" value="<?= escapar($_SESSION['token']) ?>">
                                        <input type="hidden" name="accion" value="cambiar_estado_tecnico">
                                        <input type="hidden" name="id" value="<?= (int) $tecnico['id_tecnico'] ?>">
                                        <button type="submit"> <?= (int) $tecnico['activo'] === 1 ? 'Dar de baja' : 'Activar' ?> </button>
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
                        <!-- Ejemplo de cómo será cada fila (se genera luego con PHP):
                        <tr>
                            <td>1</td>
                            <td>María López</td>
                            <td>Samsung</td>
                            <td>Galaxy A54</td>
                            <td>Blanco</td>
                            <td>Funda</td>
                            <td>Pantalla rota</td>
                            <td>2026-12-03</td>
                            <td>
                                <form action="index.php" method="post">
                                    <input type="hidden" name="idReparacion" value="1">
                                    <select name="tecnicoAsignado" required>
                                        <option value="">Selecciona técnico</option>
                                    </select>
                                    <button type="submit" name="accion" value="asignar">Asignar y aceptar</button>
                                </form>
                            </td>
                            <td>
                                <form action="index.php" method="post">
                                    <input type="hidden" name="idReparacion" value="1">
                                    <button type="submit" name="accion" value="eliminar">Eliminar</button>
                                </form>
                            </td>
                        </tr>
                        -->
                    </tbody>
                </table>
            </section>

            <section>
                <h2>Agregar nuevo producto</h2>
                <form action="index.php" method="post">
                    <div>
                        <label for="nombreProd">Nombre del producto:</label>
                        <input type="text" id="nombreProd" name="nombreProd" maxlength="120" placeholder="Ej. Pantalla OLED iPhone 13" pattern="[A-Za-zÁÉÍÓÚáéíóúÜüÑñ0-9 .+\/\-]+" title="Solo letras, números, espacios y los símbolos . + / -" required>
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
                        <input type="text" id="subcategoriaProd" maxlength="80" name="subcategoriaProd" placeholder="Ej. Pantalla o Smartphone" pattern="[A-Za-zÁÉÍÓÚáéíóúÜüÑñ0-9 .+\/\-]+" title="Solo letras, números, espacios y los símbolos . + / -" required>
                    </div>

                    <div>
                        <label for="MarcaProd">Marca:</label>
                        <input type="text" maxlength="60" id="MarcaProd" name="MarcaProd" placeholder="Ej. Apple" pattern="[A-Za-zÁÉÍÓÚáéíóúÜüÑñ0-9 .\-]+" title="Solo letras, números, espacios, punto y guion." required>
                    </div>

                    <div>
                        <label for="modeloProd">Modelo compatible:</label>
                        <input type="text" maxlength="100" id="modeloProd" name="modeloProd" placeholder="Ej. iPhone 13" pattern="[A-Za-zÁÉÍÓÚáéíóúÜüÑñ0-9 .+\/\-\(\)]+" title="Solo letras, números, espacios y los símbolos . + / - ( )" required>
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
                        <input type="number" id="stockProd" name="stockProd" min="0" max="100000" step="1" required>
                    </div>

                    <div>
                        <label for="precioProd">Precio:</label>
                        <input type="number" id="precioProd" name="precioProd" min="0.01" max="99999999.99" step="0.01" required>
                    </div>

                    <button type="submit">Guardar producto</button>
                </form>
            </section>

            <section>
                <h2>Reabastecimiento de Stock</h2>
                <form action="index.php" method="post">
                    <div>
                        <label for="productoStock">Producto:</label>
                        <select id="productoStock" name="productoStock" required>
                            <option value="">Selecciona un producto</option>
                        </select>
                    </div>

                    <div>
                        <label for="cantidadStock">Cantidad a agregar:</label>
                        <input type="number" id="cantidadStock" name="cantidadStock" min="1" max="100000" step="1" placeholder="Ej. 10" required>
                    </div>

                    <div>
                        <label for="fechaStock">Fecha de reposición:</label>
                        <input type="date" id="fechaStock" name="fechaStock" required>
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
                    <tbody id="tablaMovimientos"></tbody>
                </table>
            </section>

            <section>
                <h2>Listado de productos</h2>

                <!-- Filtro por categoría -->
                <form action="index.php" method="get">
                    <label for="filtroCategoria">Categoría:</label>
                    <select id="filtroCategoria" name="categoria">
                        <option value="">Todas</option>
                        <option value="Repuesto">Repuesto</option>
                        <option value="Telefono">Teléfono</option>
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
                            <th>Acciones</th>
                        </tr>
                    </thead>
                    <tbody id="tablaProductos"></tbody>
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
                            <option value="Solicitada">Solicitada</option>
                            <option value="Asignada">Asignada</option>
                            <option value="Sin Stock">Sin Stock</option>
                            <option value="Cotizada">Cotizada</option>
                            <option value="En Reparación">En Reparación</option>
                            <option value="Intercambio Aceptado">Intercambio Aceptado</option>
                            <option value="Cancelada">Cancelada</option>
                            <option value="Reparado">Reparado</option>
                            <option value="Entregado">Entregado</option>
                        </select>
                    </div>

                    <div>
                        <label for="filtroTecnico">Técnico:</label>
                        <select id="filtroTecnico" name="tecnico">
                            <option value="">Todos</option>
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
                            <th>Color</th>
                            <th>Falla reportada</th>
                            <th>Técnico asignado</th>
                            <th>Repuestos utilizados</th>
                            <th>Nota técnica</th>
                            <th>Intercambio</th>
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
                        <!-- Acciones por fila (se genera luego con PHP):
                            - "Marcar entregado": solo cuando el estado sea Reparado
                            - "Eliminar" -->
                    </tbody>
                </table>
            </section>

        </main>
    </body>
</html>