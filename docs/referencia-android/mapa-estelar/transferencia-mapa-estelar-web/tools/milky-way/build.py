"""Deterministic offline registration and star suppression; no Android/catalog writes.
Requires Python, numpy, scipy, Pillow and opencv-python. Input is the public 6000x3000
ESO JPEG; output is 2048x1024. No AI processing. Run from repository root.
"""
from pathlib import Path
import hashlib, json, sqlite3
import numpy as np
from PIL import Image
from scipy.ndimage import gaussian_filter, maximum_filter
from scipy.spatial import cKDTree
from scipy.spatial.transform import Rotation
import cv2

ROOT = Path(__file__).resolve().parents[2]
SOURCE = ROOT / 'tools/milky-way/sources/eso0932a.jpg'
OUTPUT = ROOT / 'app/src/main/assets/star-map'
URL = 'https://cdn.eso.org/images/large/eso0932a.jpg'

def main():
    assert hashlib.sha256(SOURCE.read_bytes()).hexdigest() == '60400c92c54b7c1bd12299c69e83b16e5b6256e7dabacc478c021758ecd28179', 'Unexpected source bytes'
    rgb = np.asarray(Image.open(SOURCE).convert('RGB'))
    assert rgb.shape == (3000, 6000, 3)
    signal = gaussian_filter(rgb.mean(2), 1.5)-gaussian_filter(rgb.mean(2), 8)
    y, x = np.where((signal == maximum_filter(signal, size=21)) & (signal > 55))
    lon, lat = np.deg2rad(180-x/6000*360), np.deg2rad(90-y/3000*180)
    photo = np.column_stack([np.cos(lat)*np.cos(lon), np.cos(lat)*np.sin(lon), np.sin(lat)])
    tree = cKDTree(photo)
    db = sqlite3.connect(f'file:{ROOT / "app/src/main/assets/star-map/aquellas-lunas-stars-test-v1.sqlite"}?mode=ro', uri=True)
    rows = db.execute('select id,name,ra_deg,dec_deg,visual_magnitude from ordinary_points where visual_magnitude<2.1 order by visual_magnitude,id').fetchall()
    db.close()
    ra, dec = np.deg2rad(np.array([[r[2], r[3]] for r in rows])).T
    catalog = np.column_stack([np.cos(dec)*np.cos(ra), np.cos(dec)*np.sin(ra), np.sin(dec)])
    # ICRS->IAU Galactic is only an initial guess, never the delivered registration.
    matrix = np.array([[-.0548755604,-.8734370902,-.4838350155], [.4941094279,-.4448296300,.7469822445],[-.8676661490,-.1980763734,.4559837762]])
    # Alternate independent identities are held out from every fit. Exclude close
    # pairs sharing a photographic source before splitting (e.g. Alpha Centauri).
    unique=[]
    for i in range(len(rows)):
        if not any(np.dot(catalog[i],catalog[j]) > np.cos(np.deg2rad(.12)) for j in unique): unique.append(i)
    train=np.array(unique[::2]); hold=np.array(unique[1::2])
    for limit in (6, 2, .6, .6, .6):
        distance, indices=tree.query(catalog[train]@matrix.T)
        errors=np.rad2deg(2*np.arcsin(distance/2))
        good=errors<limit
        assert good.sum()>=20
        matrix=Rotation.align_vectors(photo[indices[good]],catalog[train[good]])[0].as_matrix()
    distance, indices=tree.query(catalog@matrix.T)
    errors=np.rad2deg(2*np.arcsin(distance/2))
    assert max(errors[train])<.35 and max(errors[hold])<.35
    assert len(set(indices[unique]))==len(unique)
    # Detection-driven masking on the downsampled photograph, not painted sky.
    small=np.asarray(Image.fromarray(rgb).resize((2048,1024),Image.Resampling.LANCZOS)).copy()
    median=cv2.medianBlur(small,5)
    excess=np.max(small.astype(float)-median,axis=2)
    mask=(excess>16).astype(np.uint8)*255
    # Saturated stars may have broad cores: include registered peaks explicitly.
    for i in unique:
        cv2.circle(mask,(round(x[indices[i]]*2048/6000),round(y[indices[i]]*1024/3000)),3,255,-1)
    mask=cv2.dilate(mask,cv2.getStructuringElement(cv2.MORPH_ELLIPSE,(5,5)))
    cleaned=cv2.inpaint(small,mask,4,cv2.INPAINT_TELEA)
    cleaned=cv2.medianBlur(cleaned,3)
    # Filtering is linear-light and periodic across longitude, not across latitude.
    linear=(cleaned/255.)**2.2
    linear=gaussian_filter(linear,(1.2,1.2,0),mode=('nearest','wrap','nearest'))
    result=np.uint8(np.clip(linear**(1/2.2)*255,0,255))
    OUTPUT.mkdir(exist_ok=True,parents=True)
    texture=OUTPUT/'milky-way-diffuse-v1.webp'
    Image.fromarray(result).save(texture,format='WEBP',lossless=True,method=6)
    records=[dict(id=r[0],name=r[1],ra=r[2],dec=r[3],magnitude=r[4],x=int(x[indices[i]]),y=int(y[indices[i]]),errorDegrees=float(errors[i]),role='fit' if i in train else 'held-out') for i,r in enumerate(rows) if i in unique]
    report=dict(source=URL,sourcePage='https://www.eso.org/public/images/eso0932a/',credit='ESO/S. Brunier',embeddedAuthors='Serge Brunier - Frédéric Tapissier',license='CC BY 4.0',licenseUrl='https://creativecommons.org/licenses/by/4.0/',conditions='https://www.eso.org/public/outreach/copyright/',sourceSha256=hashlib.sha256(SOURCE.read_bytes()).hexdigest(),textureSha256=hashlib.sha256(texture.read_bytes()).hexdigest(),size=[2048,1024],projection='equirectangular: longitude=180-360*x/6000, latitude=90-180*y/3000; empirical rotated frame, NOT IAU Galactic',equatorialToPanorama=matrix.tolist(),pixelConvention='continuous coordinates; texture sampling uses texel centers',fitCount=len(train),heldOutCount=len(hold),fitRmsDegrees=float(np.sqrt(np.mean(errors[train]**2))),heldOutRmsDegrees=float(np.sqrt(np.mean(errors[hold]**2))),maxHeldOutDegrees=float(max(errors[hold])),acceptanceDegrees=.35,maskFraction=float(np.mean(mask>0)),adaptations='Lanczos downsample; point-source residual mask + registered bright cores; dilation; Telea inpainting; median 3; linear-light Gaussian sigma 1.2 px with periodic longitude. No AI.',references=records)
    (OUTPUT/'milky-way-registration-v1.json').write_text(json.dumps(report,ensure_ascii=False,indent=2)+'\n',encoding='utf-8')
    print(json.dumps({k:report[k] for k in ['fitCount','heldOutCount','fitRmsDegrees','heldOutRmsDegrees','maxHeldOutDegrees','maskFraction','textureSha256']},indent=2))

if __name__=='__main__': main()
