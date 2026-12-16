const fs=require('fs');
const L=['0001101','0011001','0010011','0111101','0100011','0110001','0101111','0111011','0110111','0001011'];
const G=L.map(c=>c.split('').reverse().map(b=>b==='1'?'0':'1').join('')).map(c=>c.split('').map(b=>b==='1'?'0':'1').join(''));
// G code = reverse of R code; R = complement of L
const R=L.map(c=>c.split('').map(b=>b==='1'?'0':'1').join(''));
const Gc=R.map(c=>c.split('').reverse().join(''));
const P=['LLLLLL','LLGLGG','LLGGLG','LLGGGL','LGLLGG','LGGLLG','LGGGLL','LGLGLG','LGLGGL','LGGLGL'];
const code='5012345678900'; const d=code.split('').map(Number);
let bits='101'; for(let i=1;i<=6;i++) bits+=(P[d[0]][i-1]==='L'?L:Gc)[d[i]]; bits+='01010'; for(let i=7;i<=12;i++) bits+=R[d[i]]; bits+='101';
const W=640,H=480,mod=4; const bw=bits.length*mod, ox=(W-bw)>>1;
const Y=Buffer.alloc(W*H,255);
for(let y=140;y<340;y++) for(let i=0;i<bits.length;i++) if(bits[i]==='1') for(let k=0;k<mod;k++) Y[y*W+ox+i*mod+k]=0;
const UV=Buffer.alloc(W*H/2,128);
const out=[Buffer.from(`YUV4MPEG2 W${W} H${H} F10:1 Ip A1:1 C420jpeg\n`)];
for(let f=0;f<10;f++) out.push(Buffer.from('FRAME\n'),Y,UV);
fs.writeFileSync(__dirname+'/cam.y4m',Buffer.concat(out)); console.log('bits',bits.length);
