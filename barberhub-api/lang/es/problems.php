<?php

declare(strict_types=1);

return [

    'solicitud-invalida' => [
        'title' => 'Solicitud inválida',
        'detail' => 'La solicitud no se puede procesar tal como viene.',
    ],
    'no-autenticado' => [
        'title' => 'No autenticado',
        'detail' => 'Debe iniciar sesión para realizar esta acción.',
    ],
    'credenciales-invalidas' => [
        'title' => 'Credenciales inválidas',
        'detail' => 'El correo o la contraseña no son correctos.',
    ],
    'prohibido' => [
        'title' => 'Acción no permitida',
        'detail' => 'No tiene permiso para realizar esta acción.',
    ],
    'no-encontrado' => [
        'title' => 'Recurso no encontrado',
        'detail' => 'El recurso solicitado no existe.',
    ],
    'metodo-no-permitido' => [
        'title' => 'Método no permitido',
        'detail' => 'La ruta no acepta el método HTTP usado.',
    ],
    'conflicto' => [
        'title' => 'Conflicto',
        'detail' => 'La solicitud choca con el estado actual del recurso.',
    ],
    'espacio-no-disponible' => [
        'title' => 'Espacio no disponible',
        'detail' => 'El horario elegido ya no está libre. Elija otro espacio.',
    ],
    'saldo-insuficiente' => [
        'title' => 'Saldo insuficiente',
        'detail' => 'El bono ya no tiene sesiones disponibles.',
    ],
    'plazo-vencido' => [
        'title' => 'Plazo vencido',
        'detail' => 'Ya pasó el plazo para cancelar o reprogramar esta reserva sin penalización.',
    ],
    'bono-vencido' => [
        'title' => 'Bono vencido',
        'detail' => 'El bono ya no está vigente.',
    ],
    'oferta-vencida' => [
        'title' => 'Oferta vencida',
        'detail' => 'La oferta caducó antes de recibir su respuesta.',
    ],
    'barberia-bloqueada' => [
        'title' => 'Barbería no disponible',
        'detail' => 'Esta barbería no está disponible en este momento.',
    ],
    'contrasena-temporal' => [
        'title' => 'Contraseña temporal',
        'detail' => 'Debe cambiar su contraseña temporal antes de usar el resto de la aplicación.',
    ],
    'bono-con-ventas' => [
        'title' => 'Bono con ventas',
        'detail' => 'El bono ya tiene ventas: solo se pueden cambiar su nombre y su precio, o retirarlo de la venta.',
    ],
    'colaborador-con-reservas' => [
        'title' => 'Colaborador con reservas',
        'detail' => 'El colaborador tiene reservas confirmadas por atender. Reprográmelas o cancélelas antes de desactivarlo.',
    ],
    'ausencia-con-reservas' => [
        'title' => 'Bloqueo sobre reservas',
        'detail' => 'El bloqueo cae sobre reservas del colaborador. Reprográmelas o cancélelas antes de guardarlo.',
    ],
    'datos-invalidos' => [
        'title' => 'Datos inválidos',
        'detail' => 'Los datos enviados no son válidos.',
    ],
    'demasiadas-solicitudes' => [
        'title' => 'Demasiadas solicitudes',
        'detail' => 'Superó el límite de solicitudes. Intente de nuevo más tarde.',
    ],
    'error-interno' => [
        'title' => 'Error interno',
        'detail' => 'Ocurrió un error inesperado. Intente de nuevo más tarde.',
    ],
    'servicio-no-disponible' => [
        'title' => 'Servicio no disponible',
        'detail' => 'El servicio no está disponible en este momento.',
    ],

];
