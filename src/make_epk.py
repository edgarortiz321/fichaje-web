import json, pathlib
from reportlab.lib.pagesizes import A4
from reportlab.pdfgen import canvas
from reportlab.lib.colors import HexColor
R=pathlib.Path(__file__).parent.parent
d=json.loads((R/'content/site.json').read_text(encoding='utf-8'))
W,H=A4; BG=HexColor('#0c0b0a'); INK=HexColor('#ece6dc'); CA=HexColor('#c9a27a'); MU=HexColor('#a59d92')
c=canvas.Canvas(str(R/'epk/FICHAJE-EPK.pdf'),pagesize=A4); c.setTitle('FICHAJE — Press kit'); c.setAuthor('FICHAJE')
def bg(): c.setFillColor(BG); c.rect(0,0,W,H,fill=1,stroke=0)
def wrap(t,x,y,w,font='Helvetica',size=10.5,lead=15,col=INK):
    c.setFont(font,size); c.setFillColor(col); line=''
    for word in t.split():
        if c.stringWidth(line+' '+word,font,size)>w: c.drawString(x,y,line.strip()); y-=lead; line=word
        else: line+=' '+word
    if line: c.drawString(x,y,line.strip()); y-=lead
    return y
# p1
bg(); c.setFillColor(CA); c.rect(0,H-14,W,14,fill=1,stroke=0)
img=R/'epk/fotos/fichaje-01-retrato-bn.jpg'
if img.exists():
    from reportlab.lib.utils import ImageReader
    c.drawImage(ImageReader(str(img)),W-250,H-300,width=210,height=210,preserveAspectRatio=True,anchor='c')
    c.setFillColor(MU); c.setFont('Helvetica',8); c.drawRightString(W-40,H-310,'Foto: @adf_visuals_')
c.setFillColor(INK); c.setFont('Helvetica-Bold',72); c.drawString(40,H-150,'FICHAJE')
c.setFillColor(CA); c.setFont('Helvetica-Bold',15); c.drawString(44,H-180,'Hecho en Ecuador.'); c.drawString(44,H-198,'Afilado en Buenos Aires.')
c.setFillColor(MU); c.setFont('Helvetica',11); c.drawString(44,H-224,'Press kit oficial · Trap latino · Hip-hop · Música urbana')
y=H-340; c.setFillColor(CA); c.setFont('Helvetica-Bold',11); c.drawString(44,y,'BIO CORTA'); y=wrap(d['bio']['short'],44,y-20,W-88,size=12,lead=18)
y-=16; c.setFillColor(CA); c.setFont('Helvetica-Bold',11); c.drawString(44,y,'BIO EXTENDIDA'); y-=20
for ch in d['bio']['chapters']:
    c.setFillColor(INK); c.setFont('Helvetica-Bold',11); c.drawString(44,y,ch['place'].upper()+' — '+ch['head']); y=wrap(ch['text'],44,y-16,W-88,col=MU)-8
y-=10
for k,v in [('Origen','Loja · Quito, Ecuador'),('Base actual','Buenos Aires, Argentina'),('Inicio','2019, como productor y beatmaker'),('Formación','Producción Musical'),('Catálogo','Más de 84 canciones publicadas, independiente')]:
    c.setFillColor(MU); c.setFont('Helvetica',10.5); c.drawString(44,y,k); c.setFillColor(INK); c.setFont('Helvetica-Bold',10.5); c.drawString(150,y,v); y-=16
c.showPage()
# p2
bg(); c.setFillColor(CA); c.rect(0,H-14,W,14,fill=1,stroke=0)
c.setFillColor(INK); c.setFont('Helvetica-Bold',40); c.drawString(40,H-80,'DISCOGRAFÍA DESTACADA')
F=d['featured']; y=H-125
c.setFillColor(CA); c.setFont('Helvetica-Bold',22); c.drawString(44,y,F['title']); y-=18
c.setFillColor(MU); c.setFont('Helvetica',10.5); c.drawString(44,y,f"{F['artists']} · {F['type']} · 27 nov 2025 · {F['label']} · {F['meta']}"); y-=24
for h in d['highlights']:
    c.setFillColor(INK); c.setFont('Helvetica-Bold',13); c.drawString(44,y,h['title']); c.setFillColor(MU); c.setFont('Helvetica',10.5); c.drawString(250,y,f"{h['artists']} · {h['type']} {h['date'][:4]}"); y-=20
y-=10; c.setFillColor(CA); c.setFont('Helvetica-Bold',11); c.drawString(44,y,'LANZAMIENTOS'); y-=18
for r in d['releases']:
    c.setFillColor(MU); c.setFont('Helvetica',10); c.drawString(44,y,str(r['year'])); c.setFillColor(INK); c.setFont('Helvetica-Bold',10.5)
    c.drawString(84,y,r['title']+(f"  (feat. {r['feat']})" if r['feat'] else '')); c.setFillColor(CA); c.setFont('Helvetica',9.5); c.drawRightString(W-44,y,r['type']); y-=15
y-=14; c.setFillColor(CA); c.setFont('Helvetica-Bold',11); c.drawString(44,y,'ESCUCHA Y REDES'); y-=18
L=d['links']
for k,v in [('Instagram',L['instagram']),('Apple Music',L['appleMusic']),('Spotify',L['spotify']),('YouTube',L['youtube'])]:
    c.setFillColor(MU); c.setFont('Helvetica',10); c.drawString(44,y,k); c.setFillColor(INK); c.drawString(130,y,v); c.linkURL(v,(130,y-3,W-44,y+10)); y-=15
y-=14; c.setFillColor(CA); c.setFont('Helvetica-Bold',11); c.drawString(44,y,'CONTACTO'); y-=18
c.setFillColor(INK); c.setFont('Helvetica',10.5)
c.drawString(44,y,'Booking · Prensa · Colaboraciones · Management: '+(d['config']['contactEmail'] or 'fchj.studio · Management @santo______6 · Instagram @fichaje.als'))
c.save(); print('pdf ok')
