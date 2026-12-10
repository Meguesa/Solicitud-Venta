<?php
declare(strict_types=1);

/** Clasificación de seguimiento, independiente de las bandejas de autorización. */
function svCorreccionActiva(array $fields): bool
{
    $estado = strtoupper(trim((string) ($fields['field_1'] ?? '')));
    $vobo = strtoupper(trim((string) ($fields['VoBo_Estatus'] ?? '')));
    return $estado === 'CORRECCION' || ($vobo === 'CORRECCION' && in_array($estado, ['BORRADOR', 'PENDIENTE FIRMA'], true));
}
function svCorreccionOrigen(array $fields): string
{
    return strtoupper(trim((string) ($fields['Cobranza_Estatus'] ?? ''))) === 'CORRECCION' ? 'Cobranza' : 'Comercial';
}
function svCorreccionMotivo(array $fields): string
{
    $keys = svCorreccionOrigen($fields) === 'Cobranza'
        ? ['Cobranza_Motivo_Correccion', 'VoBo_Motivo_Correccion', 'VoBo_Observaciones', 'Motivo_Correccion']
        : ['VoBo_Motivo_Correccion', 'VoBo_Observaciones', 'Motivo_Correccion'];
    foreach ($keys as $key) {
        $v = trim(html_entity_decode(strip_tags((string) ($fields[$key] ?? '')), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if ($v !== '') return $v;
    }
    return '';
}
function svCorreccionResumen(array $fields, string $folio): array
{
    $origen = svCorreccionOrigen($fields);
    return ['folio'=>$folio, 'vendedor'=>(string)($fields['Vendedor_Nombre']??''),
        'estatus'=>(string)($fields['field_1']??''), 'origen'=>$origen,
        'fecha'=>(string)($fields[$origen==='Cobranza'?'Cobranza_Fecha':'VoBo_Fecha']??''),
        'motivo'=>svCorreccionMotivo($fields)];
}
function svCorreccionCorreoHtml(string $folio,string $motivo,string $etapa): string
{
    $h=static fn(string $v):string=>htmlspecialchars($v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
    $origen=$etapa==='cobranza'?'Cobranza':'Comercial';
    return '<html><body style="font-family:Arial,sans-serif"><h2>Solicitud de Venta: corrección requerida</h2>'
        . '<p><strong>Folio:</strong> '.$h($folio).'</p><p><strong>Origen:</strong> '.$h($origen).'</p>'
        . '<p><strong>Motivo:</strong> '.nl2br($h($motivo)).'</p>'
        . '<p>Ingresa con tu cuenta al Portal Interno, sección Mis solicitudes. Abre el folio existente, atiende el motivo y vuelve a enviarlo a Vo.Bo. Comercial. No crees otra solicitud.</p>'
        . '<p><a href="https://portal.juanpablo.com.mx/solicitud-venta/inicio/">Abrir Mis solicitudes</a></p></body></html>';
}
/** Notificación exclusivamente al vendedor registrado; los revisores conservan seguimiento en su bandeja. */
function svNotificarCorreccionVendedor(string $token,array $config,string $folio,array $principal,string $etapa,string $motivo,string $fecha): array
{
    $intentado=false;
    $destinatarios=[];
    $archivo='_NOTIFICACION_CORRECCION_'.($etapa==='cobranza'?'COBRANZA':'COMERCIAL').'.json';
    try {
        $destinatarios=svNormalizarDestinatarios([(string)($principal['Vendedor_Correo']??'')]);
        if(count($destinatarios)!==1)throw new RuntimeException('Vendedor sin correo válido.');
        $mail=svNotificacionesConfig();
        // La transición ya quedó registrada en todos los componentes. El envío
        // no modifica estados ni se reintenta automáticamente ante incertidumbre.
        $intentado=true;
        svEnviarCorreoGraph($token,$mail['sender'],$destinatarios,'Corrección requerida | '.$folio,svCorreccionCorreoHtml($folio,$motivo,$etapa));
        $estado='ACEPTADO_POR_GRAPH';
    } catch(Throwable $error) {
        $estado=svEstadoResultadoEnvio($intentado,$error->getMessage());
        error_log('Solicitud Venta notificación corrección '.$folio.' '.$etapa.': '.$estado);
    }
    $evidencia=true;
    try {
        svGuardarEvidenciaNotificacion($token,$config['siteId'],$folio,$archivo,[
            'version'=>1,'folio'=>$folio,'etapa'=>$etapa,'fechaCorreccion'=>$fecha,
            'estado'=>$estado,'destinatarios'=>$destinatarios,'actualizadoUtc'=>gmdate('c')
        ]);
    } catch(Throwable $error) {
        $evidencia=false;
        error_log('Solicitud Venta evidencia corrección '.$folio.': no registrada');
    }
    return ['estado'=>$estado,'evidencia'=>$evidencia];
}
