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
