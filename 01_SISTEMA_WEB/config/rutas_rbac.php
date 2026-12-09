<?php
// config/rutas_rbac.php
// Mapa declarativo de rutas del backend y permisos requeridos.
//
// Este archivo no contiene concesiones rol -> permiso. Las concesiones viven en
// las tablas `permisos` y `rol_permiso` de la base de datos.
//
// Estructura:
//   recurso => [
//     'metodos'  => ['GET', 'POST', ...],   // métodos con al menos una acción válida
//     'acciones' => [
//       'action' => [
//         'METODO' => [
//           'permiso'       => 'codigo',             // permiso exacto
//           'cualquiera'    => ['codigo', ...],      // al menos uno de estos
//           'condicionales' => ['codigo', ...],      // adicionales que el controlador puede exigir
//           'no_operacion'  => true,                 // acción reconocida solo para 405; el método válido da 404
//         ],
//       ],
//     ],
//   ]
//
// `condicionales` solo acompaña a una regla con `cualquiera`. El controlador
// resuelve el caso concreto (por ejemplo, crear vs. editar o cancelar) llamando
// a Acceso::autorizarOperacion() después de Acceso::autorizarRuta().


return [
    'dashboard' => [
        'metodos'  => ['GET'],
        'acciones' => [
            '' => [
                'GET' => ['permiso' => 'dashboard.ver'],
            ],
        ],
    ],

    'materia_prima' => [
        'metodos'  => ['GET', 'POST', 'DELETE'],
        'acciones' => [
            '' => [
                'GET'    => ['permiso' => 'materia_prima.ver'],
                'POST'   => ['cualquiera' => ['materia_prima.crear', 'materia_prima.editar']],
                'DELETE' => ['permiso' => 'materia_prima.eliminar'],
            ],
            'listar' => [
                'GET' => ['permiso' => 'materia_prima.ver'],
            ],
            'eliminar' => [
                'POST' => ['permiso' => 'materia_prima.eliminar'],
            ],
        ],
    ],

    'proveedores' => [
        'metodos'  => ['GET', 'POST', 'DELETE'],
        'acciones' => [
            '' => [
                'GET'    => ['permiso' => 'proveedores.ver'],
                'POST'   => ['cualquiera' => ['proveedores.crear', 'proveedores.editar']],
                'DELETE' => ['permiso' => 'proveedores.eliminar'],
            ],
            'listar' => [
                'GET' => ['permiso' => 'proveedores.ver'],
            ],
            'eliminar' => [
                'POST' => ['permiso' => 'proveedores.eliminar'],
            ],
        ],
    ],

    'productos' => [
        'metodos'  => ['GET', 'POST', 'DELETE'],
        'acciones' => [
            '' => [
                'GET'    => ['permiso' => 'productos.ver'],
                'POST'   => ['cualquiera' => ['productos.crear', 'productos.editar']],
                'DELETE' => ['permiso' => 'productos.eliminar'],
            ],
            'listar' => [
                'GET' => ['permiso' => 'productos.ver'],
            ],
            'eliminar' => [
                'POST' => ['permiso' => 'productos.eliminar'],
            ],
        ],
    ],

    'empleados' => [
        'metodos'  => ['GET', 'POST', 'DELETE'],
        'acciones' => [
            '' => [
                'GET'    => ['permiso' => 'empleados.ver'],
                'POST'   => ['cualquiera' => ['empleados.crear', 'empleados.editar']],
                'DELETE' => ['permiso' => 'empleados.eliminar'],
            ],
            'listar' => [
                'GET' => ['permiso' => 'empleados.ver'],
            ],
            'eliminar' => [
                'POST' => ['permiso' => 'empleados.eliminar'],
            ],
        ],
    ],

    'kardex' => [
        'metodos'  => ['GET', 'POST'],
        'acciones' => [
            '' => [
                'GET'  => ['permiso' => 'kardex.ver'],
                'POST' => ['permiso' => 'kardex.registrar'],
            ],
            'listar' => [
                'GET' => ['permiso' => 'kardex.ver'],
            ],
            'resumen' => [
                'GET' => ['permiso' => 'kardex.ver'],
            ],
            'registrar' => [
                'POST' => ['permiso' => 'kardex.registrar'],
            ],
            // Acciones reconocidas solo para conservar el 405 con Allow: POST.
            // Si se invocan por POST, no son operaciones reales: 404.
            'actualizar' => [
                'POST' => ['no_operacion' => true],
            ],
            'eliminar' => [
                'POST' => ['no_operacion' => true],
            ],
        ],
    ],

    'produccion' => [
        'metodos'  => ['GET', 'POST', 'DELETE'],
        'acciones' => [
            '' => [
                'GET'    => ['permiso' => 'produccion.ver'],
                'POST'   => [
                    'cualquiera'    => ['produccion.crear', 'produccion.editar'],
                    'condicionales' => ['produccion.cancelar'],
                ],
                'DELETE' => ['permiso' => 'produccion.eliminar'],
            ],
            'listar' => [
                'GET' => ['permiso' => 'produccion.ver'],
            ],
            'obtener' => [
                'GET' => ['permiso' => 'produccion.ver'],
            ],
            'insumos' => [
                'GET' => ['permiso' => 'produccion.insumos.ver'],
            ],
            'agregar_insumo' => [
                'POST' => ['permiso' => 'produccion.insumos.agregar'],
            ],
            'eliminar_insumo' => [
                'POST'   => ['permiso' => 'produccion.insumos.quitar'],
                'DELETE' => ['permiso' => 'produccion.insumos.quitar'],
            ],
            'mano_obra' => [
                'GET' => ['permiso' => 'produccion.mano_obra.ver'],
            ],
            'agregar_mano_obra' => [
                'POST' => ['permiso' => 'produccion.mano_obra.agregar'],
            ],
            'eliminar_mano_obra' => [
                'POST'   => ['permiso' => 'produccion.mano_obra.quitar'],
                'DELETE' => ['permiso' => 'produccion.mano_obra.quitar'],
            ],
            'eliminar' => [
                'POST' => ['permiso' => 'produccion.eliminar'],
            ],
        ],
    ],

    'costos' => [
        'metodos'  => ['GET', 'POST', 'DELETE'],
        'acciones' => [
            '' => [
                'GET'    => ['permiso' => 'costos.ver'],
                'POST'   => ['cualquiera' => ['costos.liquidar', 'costos.editar']],
                'DELETE' => ['permiso' => 'costos.eliminar'],
            ],
            'listar' => [
                'GET' => ['permiso' => 'costos.ver'],
            ],
            'calcular_reales' => [
                'GET' => ['permiso' => 'costos.ver'],
            ],
            'ficha' => [
                'GET' => ['permiso' => 'costos.ver'],
            ],
            'cif' => [
                'GET' => ['permiso' => 'costos.cif.ver'],
            ],
            'agregar_cif' => [
                'POST' => ['permiso' => 'costos.cif.agregar'],
            ],
            'eliminar_cif' => [
                'POST'   => ['permiso' => 'costos.cif.eliminar'],
                'DELETE' => ['permiso' => 'costos.cif.eliminar'],
            ],
            'eliminar' => [
                'POST' => ['permiso' => 'costos.eliminar'],
            ],
        ],
    ],

    'usuarios' => [
        'metodos'  => ['GET', 'POST', 'DELETE'],
        'acciones' => [
            '' => [
                'GET'    => ['permiso' => 'usuarios.ver'],
                'POST'   => ['cualquiera' => ['usuarios.crear', 'usuarios.editar']],
                'DELETE' => ['permiso' => 'usuarios.eliminar'],
            ],
            'listar' => [
                'GET' => ['permiso' => 'usuarios.ver'],
            ],
            'obtener' => [
                'GET' => ['permiso' => 'usuarios.ver'],
            ],
            'roles' => [
                'GET' => ['cualquiera' => ['usuarios.ver', 'usuarios.crear', 'usuarios.editar']],
            ],
            'cambiar_estado' => [
                'POST' => ['permiso' => 'usuarios.cambiar_estado'],
            ],
            'eliminar' => [
                'POST' => ['permiso' => 'usuarios.eliminar'],
            ],
        ],
    ],
];
