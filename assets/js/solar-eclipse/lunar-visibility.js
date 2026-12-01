// Runtime visibility on a geodetic WGS84 surface. Coordinates come only from PHP.
export const visibilityColors = {totality:[255,123,170],partial:[255,193,86],penumbra:[91,225,191]};
export const lunarPhase = (utc, contacts) => {
  const t=Date.parse(utc), inside=(a,b)=>contacts[a] && contacts[b] && t>=Date.parse(contacts[a]) && t<=Date.parse(contacts[b]);
  return inside('U2','U3') ? 'Totalidad' : inside('U1','U4') ? 'Parcialidad' : inside('P1','P4') ? 'Penumbra' : 'Fuera del eclipse';
};
export function visibilityClass(normal, support, groups) {
  // dot(M - observer, geodeticNormal) > 0: centre above geometric horizon.
  for (const key of ['totality','partial','penumbra']) {
    for (const m of groups[key]) if (normal[0]*m.x+normal[1]*m.y+normal[2]*m.z>support) return key;
  }
  return null;
}
export function buildVisibility(lunar, width=720, height=360) {
  const groups={totality:[],partial:[],penumbra:[]}, c=lunar.contacts;
  const samples=[...lunar.frames,...lunar.contact_samples];
  for (const f of samples) {
    const t=Date.parse(f.utc);
    for (const [key,a,b] of [['totality','U2','U3'],['partial','U1','U4'],['penumbra','P1','P4']]) {
      if(c[a] && c[b] && t>=Date.parse(c[a]) && t<=Date.parse(c[b])) groups[key].push(f.moon);
    }
  }
  const classes=new Uint8Array(width*height), keys=[null,'penumbra','partial','totality'];
  const counts={totality:0,partial:0,penumbra:0,none:0};
  for(let y=0;y<height;y++) {
    const lat=(90-(y+.5)*180/height)*Math.PI/180, sin=Math.sin(lat), cos=Math.cos(lat);
    const n=6378.14/Math.sqrt(1-.00669438*sin*sin);
    const support=n*(cos*cos+(1-.00669438)*sin*sin);
    for(let x=0;x<width;x++) {
      const lon=((x+.5)*360/width-180)*Math.PI/180;
      const key=visibilityClass([cos*Math.cos(lon),cos*Math.sin(lon),sin],support,groups);
      classes[y*width+x]=keys.indexOf(key);counts[key || 'none']++;
    }
  }
  return {classes,keys,width,height,counts};
}
export function paintVisibility(context, visibility, enabled) {
  const {classes,keys,width,height}=visibility;
  const canvas=document.createElement('canvas');canvas.width=width;canvas.height=height;
  const ctx=canvas.getContext('2d'), pixels=ctx.createImageData(width,height);
  classes.forEach((value,i)=>{
    const key=keys[value];if(!key || !enabled(key))return;
    pixels.data.set([...visibilityColors[key],112],i*4);
  });
  ctx.putImageData(pixels,0,0);
  context.clearRect(0,0,context.canvas.width,context.canvas.height);
  context.drawImage(canvas,0,0,context.canvas.width,context.canvas.height);
}
