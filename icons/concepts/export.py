import sys, os, json
from PIL import Image, ImageFilter, ImageDraw
src, out = sys.argv[1], sys.argv[2]
im = Image.open(src).convert('RGB')
def save(img, rel, size):
    p = os.path.join(out, rel); os.makedirs(os.path.dirname(p), exist_ok=True)
    img.resize((size,size), Image.LANCZOS).save(p, optimize=True)
# master
save(im, 'icon-1024.png', 1024)
# iOS (opaque, square corners; iOS applies mask)
ios = {'Icon-20@2x':40,'Icon-20@3x':60,'Icon-29@2x':58,'Icon-29@3x':87,'Icon-40@2x':80,'Icon-40@3x':120,
       'Icon-60@2x':120,'Icon-60@3x':180,'Icon-20':20,'Icon-29':29,'Icon-40':40,'Icon-76':76,'Icon-76@2x':152,
       'Icon-83.5@2x':167,'Icon-1024':1024}
for n,s in ios.items(): save(im, f'ios/{n}.png', s)
# Android legacy launcher
dens = {'mdpi':1,'hdpi':1.5,'xhdpi':2,'xxhdpi':3,'xxxhdpi':4}
def rounded(img, s, r=0.18):
    a = img.resize((s,s), Image.LANCZOS).convert('RGBA')
    m = Image.new('L',(s*4,s*4),0); ImageDraw.Draw(m).rounded_rectangle((0,0,s*4-1,s*4-1),radius=int(s*4*r),fill=255)
    a.putalpha(m.resize((s,s),Image.LANCZOS)); return a
def circle(img, s):
    a = img.resize((s,s), Image.LANCZOS).convert('RGBA')
    m = Image.new('L',(s*4,s*4),0); ImageDraw.Draw(m).ellipse((0,0,s*4-1,s*4-1),fill=255)
    a.putalpha(m.resize((s,s),Image.LANCZOS)); return a
for d,k in dens.items():
    s=int(48*k); os.makedirs(f'{out}/android/mipmap-{d}',exist_ok=True)
    rounded(im,s).save(f'{out}/android/mipmap-{d}/ic_launcher.png', optimize=True)
    circle(im,s).save(f'{out}/android/mipmap-{d}/ic_launcher_round.png', optimize=True)
    # adaptive: 108dp layers; art fills the 72dp visible area, blurred art behind for parallax
    L=int(108*k); v=int(72*k); off=(L-v)//2
    bg = im.resize((L,L),Image.LANCZOS).filter(ImageFilter.GaussianBlur(L/18))
    bg.save(f'{out}/android/mipmap-{d}/ic_launcher_background.png', optimize=True)
    fg = Image.new('RGBA',(L,L),(0,0,0,0)); fg.paste(im.resize((v,v),Image.LANCZOS),(off,off))
    fg.save(f'{out}/android/mipmap-{d}/ic_launcher_foreground.png', optimize=True)
os.makedirs(f'{out}/android/mipmap-anydpi-v26',exist_ok=True)
xml='''<?xml version="1.0" encoding="utf-8"?>
<adaptive-icon xmlns:android="http://schemas.android.com/apk/res/android">
    <background android:drawable="@mipmap/ic_launcher_background"/>
    <foreground android:drawable="@mipmap/ic_launcher_foreground"/>
    <monochrome android:drawable="@mipmap/ic_launcher_foreground"/>
</adaptive-icon>
'''
xml=xml.replace('    <monochrome android:drawable="@mipmap/ic_launcher_foreground"/>\n','')
for n in ('ic_launcher.xml','ic_launcher_round.xml'):
    open(f'{out}/android/mipmap-anydpi-v26/{n}','w').write(xml)
save(im,'android/play-store-512.png',512)
# Web / PWA
for s in (16,32,48,96): save(im, f'web/favicon-{s}.png', s)
im.resize((256,256),Image.LANCZOS).save(f'{out}/web/favicon.ico', sizes=[(16,16),(32,32),(48,48)])
save(im,'web/apple-touch-icon.png',180)
for s in (192,512): save(im, f'web/icon-{s}.png', s)
# maskable: art at 86% on blurred bed so key content sits in the 80% safe circle
M=512; inner=int(M*0.86); bed=im.resize((M,M),Image.LANCZOS).filter(ImageFilter.GaussianBlur(24))
bed.paste(im.resize((inner,inner),Image.LANCZOS),((M-inner)//2,)*2)
bed.save(f'{out}/web/icon-maskable-512.png', optimize=True)
bed.resize((192,192),Image.LANCZOS).save(f'{out}/web/icon-maskable-192.png', optimize=True)
json.dump({"icons":[
 {"src":"icons/web/icon-192.png","sizes":"192x192","type":"image/png","purpose":"any"},
 {"src":"icons/web/icon-512.png","sizes":"512x512","type":"image/png","purpose":"any"},
 {"src":"icons/web/icon-maskable-192.png","sizes":"192x192","type":"image/png","purpose":"maskable"},
 {"src":"icons/web/icon-maskable-512.png","sizes":"512x512","type":"image/png","purpose":"maskable"}]},
 open(f'{out}/web/manifest-icons.json','w'), indent=2)
