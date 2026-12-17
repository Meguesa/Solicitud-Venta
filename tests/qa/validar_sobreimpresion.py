from pathlib import Path
import json, sys, subprocess
from pypdf import PdfReader
root=Path(sys.argv[1])
expected=json.loads((root/'expected.json').read_text())

# Calibración Apodaca, coordenadas exactas de los widgets del PDF autorizado.
AF_APODACA = [
    (1, 'cliente_no', [213.37, 848.052228, 302.775, 863.710228], 0, 0),
    (1, 'solicitud_no', [357.9, 847.452228, 441.286, 863.084228], 0, 0),
    (1, 'nombres', [64.491, 778.828228, 302.418, 794.109228], 0, 0),
    (1, 'paterno', [345.5, 778.228228, 440.917, 792.892228], 0, 0),
    (1, 'materno', [447.868, 777.633228, 578.413, 792.449228], 0, 0),
    (1, 'nac_dia', [113.583, 762.049228, 180.884, 774.555228], 1, 0),
    (1, 'nac_mes', [186.845, 761.832228, 231.064, 774.238228], 1, 0),
    (1, 'nac_ano', [239.031, 761.524228, 302.319, 774.012228], 1, 0),
    (1, 'edad', [335.375, 761.111228, 397.661, 773.595228], 1, 0),
    (1, 'calle', [56.124, 708.993228, 210.748, 725.946228], 0, 0),
    (1, 'numero', [233.748, 708.689228, 280.996, 725.177228], 0, 0),
    (1, 'entre_calles', [313.026, 707.398228, 579.048, 724.834228], 0, 0),
    (1, 'colonia', [63.065, 691.878228, 167.5, 706.578228], 0, 0),
    (1, 'municipio', [214.595, 691.387228, 280.898, 705.922228], 0, 0),
    (1, 'estado', [318.959, 690.831228, 409.349, 705.470228], 0, 0),
    (1, 'cp', [438.376, 690.523228, 480.599, 704.953228], 0, 0),
    (1, 'telefono', [506.614, 690.097228, 578.944, 704.658228], 0, 0),
    (1, 'descripcion', [39.608, 410.700165, 573.413, 434.369165], 0, 4096),
    (1, 'subtotal', [74.375, 338.40252, 174.76, 354.08952], 2, 0),
    (1, 'iva', [205.781, 337.81152, 311.184, 353.52152], 2, 0),
    (1, 'intereses', [356.245, 337.19952, 452.622, 352.86952], 2, 0),
    (1, 'total', [485.644, 336.67452, 573.999, 352.30952], 2, 0),
    (1, 'letra', [106.395, 320.40452, 573.9, 335.64652], 0, 0),
    (1, 'sustituto', [107.792, 201.019811, 573.213, 214.215811], 0, 0),
    (1, 'beneficiario_1', [115.756, 177.483228, 573.147, 190.644228], 0, 0),
    (1, 'beneficiario_2', [123.72, 165.285228, 573.081, 178.411228], 0, 0),
    (2, 'nombre_proveedor_firma', [35.136, 80.4282283, 284.068, 92.0562283], 1, 0),
    (2, 'nombre_cliente_firma', [328.179, 82.1822284, 578.113, 93.8152283], 1, 0),
    (2, 'dia_firma', [90.497, 43.2472284, 132.702, 55.6652283], 1, 0),
    (2, 'mes_firma', [137.664, 43.5292283, 182.88, 55.9652283], 1, 0),
    (2, 'ano_firma', [186.838, 43.8232284, 230.047, 56.2472284], 1, 0),
    (2, 'nombre_sustituto_firma', [330.357, 44.6822284, 574.268, 56.2792283], 1, 0),
]

# Rectángulos exactos Lote 3408 V4 y TS 3410 (rectángulos de clipping + matrices cm).
LOTE_CALIBRADO = [
    (1, 'cliente_no', [213.285, 850.356583, 302.697, 865.542583], 0, 0),
    (1, 'solicitud_no', [363.563291, 850.356583, 446.943291, 865.542583], 0, 0),
    (1, 'nombres', [70.1102913, 781.495583, 308.201291, 795.675583], 0, 0),
    (1, 'paterno', [351.359291, 781.495583, 446.810291, 795.675583], 0, 0),
    (1, 'materno', [453.815291, 781.495583, 584.415291, 795.675583], 0, 0),
    (1, 'nac_dia', [113.608, 764.274583, 180.944, 776.430583], 1, 0),
    (1, 'nac_mes', [186.938, 764.274583, 231.168, 776.430583], 1, 0),
    (1, 'nac_ano', [239.173, 764.274583, 302.487, 776.430583], 1, 0),
    (1, 'edad', [335.607, 764.274583, 397.912, 776.430583], 1, 0),
    (1, 'calle', [61.8512913, 711.588583, 216.618291, 727.801583], 0, 0),
    (1, 'numero', [239.683291, 711.588583, 286.943291, 727.801583], 0, 0),
    (1, 'entre_calles', [319.054291, 711.588583, 585.322291, 727.801583], 0, 0),
    (1, 'colonia', [68.8302913, 694.360583, 173.364291, 708.548583], 0, 0),
    (1, 'municipio', [220.548291, 694.360583, 286.896291, 708.548583], 0, 0),
    (1, 'estado', [325.042291, 694.360583, 415.499291, 708.548583], 0, 0),
    (1, 'cp', [444.608291, 694.360583, 486.833291, 708.548583], 0, 0),
    (1, 'telefono', [512.932291, 694.360583, 585.295291, 708.548583], 0, 0),
    (1, 'propiedad', [415.129646, 441.76352, 580.064646, 449.27552], 0, 0),
    (1, 'manzana', [144.327291, 402.780874, 238.899291, 414.966874], 0, 0),
    (1, 'seccion', [281.109291, 402.780874, 379.699291, 414.966874], 0, 0),
    (1, 'lote', [409.846291, 402.780874, 519.493291, 414.966874], 0, 0),
    (1, 'subtotal', [67.824, 262.790228, 167.479, 277.019228], 2, 0),
    (1, 'iva', [201.651, 262.790228, 303.312, 277.019228], 2, 0),
    (1, 'intereses', [351.577, 262.790228, 447.194, 277.019228], 2, 0),
    (1, 'total', [484.397, 262.790228, 579.001, 277.019228], 2, 0),
    (1, 'letra', [100.974, 244.493228, 577.967, 257.707228], 0, 0),
    (2, 'deudor_nombre', [32.095, 907.431, 163.985, 926.404], 0, 0),
    (2, 'deudor_parentesco', [170.949, 908.292, 303.84, 927.271], 0, 0),
    (2, 'deudor_nacimiento', [309.803, 909.153, 441.683, 928.126], 0, 0),
    (2, 'deudor_domicilio', [448.657, 910.014, 579.527, 928.981], 0, 0),
    (2, 'dia_firma', [236.298, 700.051228, 276.59, 715.418228], 1, 0),
    (2, 'mes_firma', [283.568, 700.344228, 327.882, 715.735228], 1, 0),
    (2, 'ano_firma', [333.855, 700.656228, 377.162, 716.041228], 1, 0),
    (2, 'nombre_proveedor_firma', [34.362, 656.476228, 284.811, 668.104228], 1, 0),
    (2, 'nombre_cliente_firma', [329.018, 658.302228, 576.445, 669.911228], 1, 0),
    (2, 'nombre_deudor_firma', [182.376, 600.904, 427.774, 612.498], 1, 0),
]
TOTAL_SERVICE_CALIBRADO = [
    (1, 'cliente_no', [226.26829134, 846.2512284, 305.76429134, 859.8532284], 0, 0),
    (1, 'solicitud_no', [353.333, 846.9492284, 441.877, 860.6002284], 0, 0),
    (1, 'proveedor', [157.451, 805.9612284, 299.26, 814.2112284], 0, 0),
    (1, 'cliente_nombre', [41.859, 796.2262284, 170.596, 804.4072284], 0, 0),
    (1, 'proveedor_declaracion', [93.445, 504.5292284, 247.272, 512.8382284], 0, 0),
    (1, 'escritura', [183.953, 495.8842284, 214.141, 503.5422284], 0, 0),
    (1, 'escritura_fecha', [255.325, 495.2462284, 327.73, 503.1272284], 0, 0),
    (1, 'notario', [431.233, 496.1722284, 545.854, 504.2742284], 0, 0),
    (1, 'notario_no', [102.569, 487.3482284, 140.799, 495.0492284], 0, 0),
    (1, 'nacionalidad', [185.859, 59.49858273, 250.194, 67.32958273], 0, 0),
    (1, 'correo', [150.734, 50.20058273, 271.333, 58.32758273], 0, 0),
    (1, 'telefono', [306.466, 48.18493706, 405.965, 56.20093706], 0, 0),
    (2, 'rfc', [291.87, 946.3022284, 396.497, 954.2112284], 0, 0),
    (2, 'calle', [217.41, 936.8042284, 491.993, 945.3582284], 0, 0),
    (2, 'numero', [529.16, 935.5862284, 545.288, 943.1592284], 0, 0),
    (2, 'colonia', [56.472, 924.24093706, 169.136, 932.17993706], 0, 0),
    (2, 'cp', [223.405, 922.82093706, 275.731, 930.53093706], 0, 0),
    (2, 'municipio', [293.795, 926.9212284, 421.547, 934.9172284], 0, 0),
    (2, 'estado', [429.551, 925.4292284, 547.248, 933.3872284], 0, 0),
    (2, 'subtotal', [74.699, 707.1212284, 173.254, 720.6762284], 2, 0),
    (2, 'iva', [207.364, 704.5782284, 308.943, 719.1582284], 2, 0),
    (2, 'intereses', [354.103, 703.0182284, 452.671, 717.5872284], 2, 0),
    (2, 'total', [488.78, 701.5472284, 573.286, 717.0762284], 2, 0),
    (2, 'letra', [102.768, 687.3572284, 572.197, 702.3182284], 0, 0),
    (3, 'ciudad_firma', [40.57, 210.19151974, 135.813, 217.92451974], 0, 0),
    (3, 'estado_firma', [140.817, 204.7572284, 224.03, 212.4632284], 0, 0),
    (3, 'dia_firma', [237.40070866, 207.83287407, 249.43670866, 215.37087407], 1, 0),
    (3, 'mes_firma', [300.55770866, 206.96587407, 341.66470866, 214.57287407], 1, 0),
    (3, 'ano_firma', [369.72770866, 207.12887407, 387.77870866, 214.68087407], 1, 0),
    (3, 'nombre_proveedor_firma', [45.637, 155.2162284, 294.247, 165.9482284], 1, 0),
    (3, 'nombre_cliente_firma', [319.299, 155.8592284, 567.906, 166.5902284], 1, 0),
]
for name, spec in expected.items():
    pdf=root/(name+'.pdf')
    r=PdfReader(pdf,strict=True)
    assert len(r.pages)==spec['pages'],name
    actual=[]
    values={}
    for index,p in enumerate(r.pages,1):
        assert list(map(float,p.mediabox))==[0,0,612,1008],name
        assert not p.get_contents().get_data().strip(),name
        for ref in p.get('/Annots',[]):
            w=ref.get_object()
            assert w['/Subtype']=='/Widget' and w['/FT']=='/Tx'
            assert int(w['/F'])&4 and not int(w['/Ff'])&1
            assert int(w['/BS']['/W'])==0 and list(w['/Border'])==[0,0,0]
            assert '/N' in w['/AP']
            actual.append((index,str(w['/T']),list(map(float,w['/Rect'])),int(w.get('/Q',0)),int(w.get('/Ff',0))))
            values[str(w['/T'])]=str(w.get('/V',''))
    assert len(r.get_fields())==len(spec['fields'])==len(actual),name
    for a,e in zip(actual,spec['fields']):
        assert a[0]==e[0] and a[1]==e[1] and a[2]==e[2:6] and a[3]==e[7] and a[4]==e[8],(name,a,e)
    if name=='AF_PREVISION':
        assert actual==AF_APODACA, 'Calibración Apodaca: rectángulos exactos'
        print('PASS AF_PREVISION: 32 campos coinciden con PDF calibrado de Apodaca')
    if name in ('LOTE','TOTAL_SERVICE'):
        reference=LOTE_CALIBRADO if name=='LOTE' else TOTAL_SERVICE_CALIBRADO
        assert actual==reference, (name,'rectángulos exactos del PDF de calibración')
        print('PASS',name,len(reference),'campos coinciden con PDF calibrado')
    if name=='TOTAL_SERVICE':
        assert not r.pages[3].get('/Annots') and not r.pages[3].get_contents().get_data().strip(), 'TS página 4 en blanco'
    for campo,valor in spec['fechaAprobacion'].items():
        assert values[campo]==valor,(name,campo,values.get(campo),valor)
    assert values['solicitud_no']=='SV-2026-999999'
    assert values['total']=='$60,000.00'
    assert values['subtotal']=='$51,724.14' and values['iva']=='$8,275.86' and values['cliente_no']==spec['referencia']
    if 'intereses' in values: assert values['intereses']=='$0.00'
    assert values['nombre_proveedor_firma']=='Ing. Gabriel Guerra Meyer'
    assert 'MUÑOZ' in values['nombre_cliente_firma']
    text=subprocess.check_output(['pdftotext','-layout',str(pdf),'-'],text=True)
    assert '60,000.00' in text and 'Guerra Meyer' in text and 'MUÑOZ' in text,(name,text)
    if spec['referencia']: assert spec['referencia'] in text,(name,text)
    subprocess.run(['pdftoppm','-f','1','-l',str(spec['pages']),'-r','100','-png',str(pdf),str(root/name)],check=True)
    print('PASS PDF editable / coordenadas / valores / render',name)
print('PASS 6 PDFs, 16 paginas, 192 campos')

# Caso de control: validar valores reales de los cuatro campos, no solo el SVG.
for template, expected_fields in {'LOTE':{'cliente_no':'ORO-831-Q','subtotal':'$93,103.45','iva':'$14,896.55','intereses':'$36,064.35','total':'$144,064.35'},'AF_PREVISION':{'cliente_no':'VI-ATMETBA-4409','subtotal':'$25,689.66','iva':'$4,110.34','intereses':'$9,951.24','total':'$39,751.24'}}.items():
    reader=PdfReader(root/('CONTROL_000071_'+template+'.pdf'),strict=True)
    fields=reader.get_fields()
    for key,value in expected_fields.items(): assert str(fields[key].get('/V',''))==value,(template,key,fields[key].get('/V'),value)
    print('PASS CONTROL PDF 000071',template,expected_fields)

# Casos calculados independientemente: precio por componente, interés con IVA
# de financiamiento, y ajuste de centavos. Comprobar el formulario y el render.
from decimal import Decimal
def moneda(cents):
    return f'${Decimal(cents)/100:,.2f}'
cases={
    3:(12214196,[
        (5000000,800000,307095,6107095),
        (2500000,400000,153550,3053550),
        (2500000,400000,153551,3053551),
    ]),
    4:(10529485,[
        (3448276,551724,211792,4211792),
        (2586207,413793,158847,3158847),
        (1724138,275862,105896,2105896),
        (862069,137931,52950,1052950),
    ]),
}
for count,(global_total,components) in cases.items():
    actual_total=0
    for i,row in enumerate(components,1):
        pdf=root/f'MULTI_{count}_{i}.pdf'
        r=PdfReader(pdf,strict=True)
        fields=r.get_fields()
        for key,num in zip(('subtotal','iva','intereses','total'),row):
            assert str(fields[key]['/V'])==moneda(num),(count,i,key,fields[key]['/V'])
        assert sum(row[:3])==row[3]
        assert str(fields['total']['/V'])!=moneda(global_total)
        assert fields['letra']['/V']
        actual_total+=int(Decimal(str(fields['total']['/V']).replace('$','').replace(',',''))*100)
        text=subprocess.check_output(['pdftotext','-layout',str(pdf),'-'],text=True)
        for num in row:
            assert moneda(num) in text,(count,i,num)
        assert moneda(global_total) not in text
    assert actual_total==global_total
    print(f'PASS {count} PDFs financiados: campos, apariencia y suma individual exacta {moneda(global_total)}')
