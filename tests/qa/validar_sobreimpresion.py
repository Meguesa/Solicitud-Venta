from pathlib import Path
import json, sys, subprocess
from pypdf import PdfReader
root=Path(sys.argv[1])
expected=json.loads((root/'expected.json').read_text())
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
