<?php
declare(strict_types=1);

// Exclusivo del paquete QA. Listas fijas, proyeccion reducida y consulta GET.
function svUiNorm(string $value): string {
    $value = strtr(trim($value), ['á'=>'a','é'=>'e','í'=>'i','ó'=>'o','ú'=>'u','Á'=>'A','É'=>'E','Í'=>'I','Ó'=>'O','Ú'=>'U']);
    return strtoupper((string) preg_replace('/\s+/', ' ', $value));
}
function svUiReference(string $area, string $reference): string {
    $reference = trim($reference);
    if ($area === 'parque') {
        if (!preg_match('/^(?:PARQUE-)?([1-9][0-9]{0,9})$/iD', $reference, $m) || (int)$m[1] > 2147483647) return '';
        return $m[1];
    }
    if ($area !== 'capillas' || !preg_match('~^[a-z0-9][a-z0-9 ._/-]{0,63}$~iD', $reference)) return '';
    return $reference;
}
function svUiFields(string $area): array {
    return $area === 'capillas' ? [
        'numeroReferencia'=>'field_1','prevision'=>'field_9','servicio'=>'field_32',
        'codigoServicio'=>'field_46','codigoAtaud'=>'field_47','numeroServicio'=>'field_48',
        'ubicacion'=>'field_39','tiempoCapillas'=>'field_45','tipoAtaud'=>'field_49',
        'titular'=>'field_7','fallecido'=>'field_2','sexo'=>'Sexo','motivo'=>'field_30',
        'fechaNacimiento'=>'field_4','fechaDefuncion'=>'FechaDefuncion'
    ] : [
        'previsionUsoInmediato'=>'PrevisionUsoInmediato','tipoServicio'=>'TipodeServicio',
        'servicio'=>'Servicio','seccion'=>'Seccion','manzana'=>'Manzana','numLoteNicho'=>'NumLote_x002f_Nicho',
        'titular'=>'Titular','fallecido'=>'TitularSubstituto','parentescoTitular'=>'ParentescoTitular',
        'fechaNacimiento'=>'FechaNacimiento','fechaDefuncion'=>'FechaDefuncion'
    ];
}
function svUiQuery(string $area, string $reference): string {
    if ($reference === '' || svUiReference($area, $reference) !== $reference) throw new InvalidArgumentException('INVALID_REFERENCE');
    $list = $area === 'capillas' ? 'a46107c3-96b4-49c4-bba5-d8b26a845c65' : 'cd8cd331-1cef-4b42-b49a-10eaa3795351';
    $filter = $area === 'capillas' ? "field_1 eq '" . $reference . "'" : 'Id eq ' . $reference;
    return "https://meguesajdjp.sharepoint.com/sites/Operaciones/_api/web/lists(guid'$list')/items?"
        . http_build_query(['$select'=>implode(',', array_merge(['Id','ModoPrueba'],array_values(svUiFields($area)))),
          '$filter'=>$filter,'$top'=>2], '', '&', PHP_QUERY_RFC3986);
}
function svUiText(mixed $value): string {
    return is_scalar($value) ? trim((string)$value) : '';
}
function svUiRecord(string $area, string $reference, array $response): array {
    $rows = $response['value'] ?? null;
    if (!is_array($rows) || !array_is_list($rows)) throw new RuntimeException('INVALID_RESPONSE');
    if (count($rows) === 0) return ['status'=>404,'message'=>'No se encontró el registro. Verifica la referencia y el origen.'];
    if (count($rows) !== 1 || isset($response['odata.nextLink']) || isset($response['@odata.nextLink'])) {
        return ['status'=>409,'message'=>'Hay más de un registro para esa referencia. No se importaron datos.'];
    }
    $row = $rows[0];
    if (!is_array($row)) throw new RuntimeException('INVALID_RESPONSE');
    $key = svUiText($area === 'capillas' ? ($row['field_1'] ?? '') : ($row['Id'] ?? $row['ID'] ?? ''));
    if (strcasecmp($key, $reference) !== 0) throw new RuntimeException('REFERENCE_MISMATCH');
    $op = svUiNorm(svUiText($row[$area === 'capillas' ? 'field_9' : 'PrevisionUsoInmediato'] ?? ''));
    if (!in_array($op,['USO INMEDIATO','UI'],true) || in_array(svUiNorm(svUiText($row['ModoPrueba'] ?? '')),['1','TRUE','SI','YES'],true)) {
        return ['status'=>409,'message'=>'Este registro no corresponde a un servicio real de Uso Inmediato.'];
    }
    $record = ['area'=>$area,'id'=>svUiText($row['Id'] ?? $row['ID'] ?? '')];
    foreach(svUiFields($area) as $name=>$field) {
        $record[$name] = svUiText($row[$field] ?? '');
    }
    if ($area === 'capillas') {
        $record['prevision']='Uso Inmediato';
        $record['qaComponent']='SERVICIO';
    } else {
        $record['previsionUsoInmediato']='Uso Inmediato';
        $section = svUiNorm($record['seccion']);
        // SAB es la denominacion historica de PLATINO en ProcaP.
        if ($section === 'SAB') $record['seccion'] = $section = 'PLATINO';
        $record['qaComponent'] = in_array($section,['PLN','SPN'],true) ? 'NICHO' :
            (in_array($section,['ORO','PLATINO','BRONCE','PLATA','SPV','SMV','SJV'],true) ? 'LOTE' : '');
    }
    return ['status'=>200,'record'=>$record];
}
function svUiReadOnly(string $url, string $token): array {
    // La URL solo se construye internamente mediante svUiQuery, nunca por el cliente.
    $curl = curl_init($url);
    curl_setopt_array($curl, [
        CURLOPT_HTTPGET=>true, CURLOPT_RETURNTRANSFER=>true, CURLOPT_FOLLOWLOCATION=>false,
        CURLOPT_CONNECTTIMEOUT=>8, CURLOPT_TIMEOUT=>20,
        CURLOPT_HTTPHEADER=>['Authorization: Bearer '.$token, 'Accept: application/json;odata=nometadata'],
        CURLOPT_SSL_VERIFYPEER=>true, CURLOPT_SSL_VERIFYHOST=>2
    ]);
    $body = curl_exec($curl);
    $status = (int)curl_getinfo($curl,CURLINFO_HTTP_CODE);
    curl_close($curl);
    $data = is_string($body) ? json_decode($body,true) : null;
    if ($status !== 200 || !is_array($data)) throw new RuntimeException('SHAREPOINT_HTTP_'.$status);
    return $data;
}
