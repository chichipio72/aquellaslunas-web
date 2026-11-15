/* Camera-synchronous progressive background. Same sky mesh/registration as the CPU renderer. */
(function(root) {
    'use strict';
    const C = root.StarMapCore;
    class StarMapBackground {
        constructor(config, changed, failed) {
            this.canvas = document.createElement('canvas');
            this.config = config;
            this.changed = changed;
            this.failed = failed;
            this.textureReady = false;
            this.textureLoading = false;
            this.textureFailed = false;
            this.key = '';
            this.lost = false;
            try {
                const gl = this.canvas.getContext('webgl', {alpha:false, antialias:false,
                    depth:false, stencil:false, preserveDrawingBuffer:true});
                if (!gl || !gl.getShaderPrecisionFormat(gl.FRAGMENT_SHADER, gl.HIGH_FLOAT).precision) return;
                this.gl = gl;
                const shader = (kind, source) => {
                    const object = gl.createShader(kind);
                    gl.shaderSource(object, source);
                    gl.compileShader(object);
                    if (!gl.getShaderParameter(object, gl.COMPILE_STATUS)) throw Error('background shader');
                    return object;
                };
                const vertex = shader(gl.VERTEX_SHADER, `
                    attribute vec2 position;
                    attribute vec2 uv;
                    attribute vec3 sky;
                    attribute float opacity;
                    varying highp vec2 textureUV;
                    varying highp vec3 skyColor;
                    varying highp float textureOpacity;
                    void main() {
                        gl_Position=vec4(position,0.0,1.0);
                        textureUV=uv; skyColor=sky; textureOpacity=opacity;
                    }`);
                const fragment = shader(gl.FRAGMENT_SHADER, `
                    precision highp float;
                    varying highp vec2 textureUV;
                    varying highp vec3 skyColor;
                    varying highp float textureOpacity;
                    uniform sampler2D panorama;
                    uniform float showTexture;
                    void main() {
                        vec3 photo=texture2D(panorama,textureUV).rgb;
                        gl_FragColor=vec4(mix(skyColor,photo,textureOpacity*showTexture),1.0);
                    }`);
                this.program = gl.createProgram();
                gl.attachShader(this.program, vertex);
                gl.attachShader(this.program, fragment);
                gl.linkProgram(this.program);
                gl.deleteShader(vertex);
                gl.deleteShader(fragment);
                if (!gl.getProgramParameter(this.program, gl.LINK_STATUS)) throw Error('background program');
                gl.useProgram(this.program);
                this.buffer = gl.createBuffer();
                gl.bindBuffer(gl.ARRAY_BUFFER, this.buffer);
                for (const [name, components, offset] of [['position',2,0],['uv',2,2],['sky',3,4],['opacity',1,7]]) {
                    const index = gl.getAttribLocation(this.program, name);
                    gl.enableVertexAttribArray(index);
                    gl.vertexAttribPointer(index, components, gl.FLOAT, false, 32, offset*4);
                }
                this.texture = gl.createTexture();
                gl.bindTexture(gl.TEXTURE_2D, this.texture);
                gl.texImage2D(gl.TEXTURE_2D,0,gl.RGB,1,1,0,gl.RGB,gl.UNSIGNED_BYTE,new Uint8Array([0,0,0]));
                gl.texParameteri(gl.TEXTURE_2D,gl.TEXTURE_WRAP_S,gl.REPEAT);
                gl.texParameteri(gl.TEXTURE_2D,gl.TEXTURE_WRAP_T,gl.CLAMP_TO_EDGE);
                gl.texParameteri(gl.TEXTURE_2D,gl.TEXTURE_MIN_FILTER,gl.LINEAR);
                gl.texParameteri(gl.TEXTURE_2D,gl.TEXTURE_MAG_FILTER,gl.LINEAR);
                this.showTexture = gl.getUniformLocation(this.program,'showTexture');
                gl.uniform1i(gl.getUniformLocation(this.program,'panorama'),0);
                this.canvas.addEventListener('webglcontextlost', event => {
                    event.preventDefault();
                    this.lost = true;
                    this.changed(); // The next frame uses the atomic CPU fallback.
                });
            } catch {
                this.lost = true;
            }
        }

        async loadTexture() {
            if (this.textureReady || this.textureLoading || this.textureFailed) return;
            this.textureLoading = true;
            try {
                const small = this.gl.getParameter(this.gl.MAX_TEXTURE_SIZE) < 4096 || (navigator.deviceMemory && navigator.deviceMemory <= 2);
                const response = await fetch(small ? this.config.textureSmall : this.config.texture);
                if (!response.ok) throw Error('texture');
                const bytes = await response.arrayBuffer();
                const hash = crypto.subtle ? Array.from(new Uint8Array(await crypto.subtle.digest('SHA-256',bytes)))
                    .map(x=>x.toString(16).padStart(2,'0')).join('') : C.sha256(bytes);
                if (hash !== (small ? this.config.textureSmallHash : this.config.textureHash)) throw Error('texture integrity');
                const bitmap = await createImageBitmap(new Blob([bytes],{type:'image/webp'}));
                try {
                    if (this.lost) return;
                    const gl = this.gl;
                    gl.bindTexture(gl.TEXTURE_2D,this.texture);
                    gl.pixelStorei(gl.UNPACK_COLORSPACE_CONVERSION_WEBGL,gl.NONE);
                    gl.texImage2D(gl.TEXTURE_2D,0,gl.RGB,gl.RGB,gl.UNSIGNED_BYTE,bitmap);
                    if (gl.getError() !== gl.NO_ERROR) throw Error('texture upload');
                    this.textureReady = true;
                    this.key = '';
                } finally { bitmap.close(); }
                this.changed();
            } catch {
                this.textureFailed = true;
                this.failed();
            } finally { this.textureLoading = false; }
        }

        retryTexture() {
            this.textureFailed = false;
            this.loadTexture();
        }

        draw(scene, state, size) {
            if (!this.gl || this.lost) return false;
            const gl = this.gl;
            if (gl.isContextLost()) { this.lost = true; return false; }
            if (state.milky) this.loadTexture();
            const key = JSON.stringify([scene.t, size.w, size.h, size.d, state.view,
                state.circle, state.direction, state.background, state.milky, state.intensity, this.textureReady]);
            if (key === this.key) return true;
            const max = gl.getParameter(gl.MAX_RENDERBUFFER_SIZE);
            const scale = Math.min(size.d, max/Math.max(size.w,size.h));
            const width = Math.max(1,Math.round(size.w*scale)), height = Math.max(1,Math.round(size.h*scale));
            if (this.canvas.width !== width) this.canvas.width = width;
            if (this.canvas.height !== height) this.canvas.height = height;
            const columns = 40, rows = Math.min(64,Math.max(24,Math.round(40*size.h/size.w)));
            const direction = C.camera(state.direction,size.w/size.h), vertices = [];
            for (let y=0;y<=rows;y++) for (let x=0;x<=columns;x++) {
                const sx=x/columns*size.w, sy=y/rows*size.h;
                const ray = state.view === 'circular'
                    ? C.diskRay([(sx-size.w/2-size.r*state.circle.p[0])/(size.r*state.circle.z),
                        (sy-size.h/2-size.r*state.circle.p[1])/(size.r*state.circle.z)])
                    : C.inverse([2*sx/size.w-1,2*sy/size.h-1],direction);
                const sky = state.background === 'realistic' ? C.background(ray,scene.objects[0].v,scene.objects[1].v,scene.fraction) : null;
                vertices.push({x:2*x/columns-1,y:1-2*y/rows,uv:C.celestialUV(scene.axes.map(a=>C.dot(ray,a))),
                    rgb:sky?.rgb??[0,0,0],alpha:Math.round(255*state.intensity*(sky?.texture??1))/255});
            }
            const data = new Float32Array(columns*rows*6*8);
            let offset=0;
            const triangle = ids => {
                const points=ids.map(i=>vertices[i]), u=points.map(p=>p.uv[0]);
                if (Math.max(...u)-Math.min(...u)>.5) for(let i=0;i<3;i++) if(u[i]<.5) u[i]+=1;
                points.forEach((p,i)=>{
                    data.set([p.x,p.y,u[i],p.uv[1],p.rgb[0]/255,p.rgb[1]/255,p.rgb[2]/255,p.alpha],offset);
                    offset+=8;
                });
            };
            for (let y=0;y<rows;y++) for(let x=0;x<columns;x++) {
                const a=y*(columns+1)+x,b=a+1,c=a+columns+1,d=c+1;
                triangle([a,b,c]); triangle([b,d,c]);
            }
            gl.viewport(0,0,width,height);
            gl.useProgram(this.program);
            gl.bindBuffer(gl.ARRAY_BUFFER,this.buffer);
            gl.bufferData(gl.ARRAY_BUFFER,data,gl.DYNAMIC_DRAW);
            gl.uniform1f(this.showTexture,state.milky&&this.textureReady?1:0);
            gl.drawArrays(gl.TRIANGLES,0,data.length/8);
            if (gl.isContextLost()) { this.lost=true; return false; }
            this.key=key;
            return true;
        }
    }
    StarMapBackground.prototype.dispose=function(){this.lost=true;if(this.gl){this.gl.getExtension('WEBGL_lose_context')?.loseContext();this.gl=null;}};
    root.StarMapBackground = StarMapBackground;
})(globalThis);
