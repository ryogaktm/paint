/* サーバー（api.php）とのつなぎ。ツール本体からは window.claude.use(名前) で使う */
{
if(location.protocol==='http:'&&!/^(localhost|127\.)/.test(location.hostname))location.replace('https:'+location.href.slice(5));
const V={'X-Nuri-V':window.nuriVer||''},api=async(q,body)=>{let r;try{r=await fetch('api.php?'+q,body===undefined?{cache:'no-store',headers:V,...(q.startsWith('a=list')&&AbortSignal.timeout?{signal:AbortSignal.timeout(9000)}:{})}:{method:'POST',headers:{'X-Nuri':'1','Content-Type':'application/json',...V},body})}catch{throw{code:'unavailable'}}
 if(r.status===401){dead?.();throw{code:'auth'}}let j=null;try{j=await r.json()}catch{}if(!r.ok||!j)throw{code:j?.error==='too_large'||r.status===413?'too_large':r.status===507?'quota_exceeded':'unavailable'};return j};
const E=encodeURIComponent,snap=(id,d)=>({id,exists:!!d,data:()=>d||undefined,metadata:{fromCache:false,hasPendingWrites:false}}),seen=new Map();
let dead=null,poke=null;
/* 席: 同時に使えるのは1台だけ。番号は 端末の番号-画面の番号 */
const rnd=()=>Math.random().toString(36).slice(2,12).padEnd(8,'0'),keep=(s,k)=>{try{let v=s.getItem(k);if(!/^[0-9a-z]{6,20}$/.test(v||'')){v=rnd();s.setItem(k,v)}return v}catch{return rnd()}};
const ua=navigator.userAgent,cid=keep(localStorage,'nuri.dev')+'-'+keep(sessionStorage,'nuri.tab'),nm=/iPhone/.test(ua)?'iPhone':/iPad/.test(ua)||navigator.platform==='MacIntel'&&navigator.maxTouchPoints>1?'iPad':/Android/.test(ua)?'Android':/Mac/.test(ua)?'Mac':/Windows/.test(ua)?'パソコン':'別の端末';
const seat={on:null,info:()=>({}),want:'1',fast:false};
const db={doc:p=>{const id=p.replace(/^works\//,'');return{get:async()=>{const d=(await api('a=get&id='+E(id))).doc;seen.set(id,d?.v||'');return snap(id,d)},set:async doc=>{await api('a=set&id='+E(id),JSON.stringify({doc,prev:seen.get(id)??''}));seen.set(id,doc.v);poke?.()}}},
 // ほかの端末の変更は、画面を見ている間だけ数秒おきに見に行く
 collection:()=>({onSnapshot:(f,err)=>{let rev='',stop=false,t=0,on=false,more=false;const go=async()=>{clearTimeout(t);if(stop)return;if(on){more=true;return}on=true;const w=seat.want,i=seat.info();try{const r=await api('a=list&rev='+E(rev)+'&me='+cid+'&nm='+E(nm)+'&want='+w+'&idle='+(i.idle|0)+(i.dirty?'&dirty=1':''));if(!r.same){rev=r.rev;f({docs:Object.entries(r.docs).map(([k,d])=>snap(k,d)),metadata:{fromCache:false,hasPendingWrites:false}})}if(r.seat?.mine&&seat.want===w)seat.want='';seat.on?.(r.seat||null,r.ver)}catch(e){if(e?.code==='auth')stop=true;else seat.on?.(null,null)}on=false;if(!stop&&(more||!document.hidden))t=setTimeout(go,more?200:seat.fast?1000:5000);more=false};
  dead=()=>{if(stop)return;stop=true;dead=null;err({code:'auth'})};poke=()=>{clearTimeout(t);t=setTimeout(go,300)};document.addEventListener('visibilitychange',()=>{if(!document.hidden)go()});addEventListener('online',go);go()}})};
const assets={upload:async b=>({id:(await api('a=upload',b)).id}),delete:id=>api('a=rm&id='+E(id),'')};
/* 保存: iPad・iPhoneは共有画面（Fresco・ファイル・写真へ）、パソコンはダウンロード */
const pad=/iP(hone|ad|od)/.test(navigator.userAgent)||navigator.platform==='MacIntel'&&navigator.maxTouchPoints>1;
const TYPE={png:'image/png',jpg:'image/jpeg',zip:'application/zip',psd:'image/vnd.adobe.photoshop'};
const save=async({filename,data})=>{const type=TYPE[filename.split('.').pop()]||'application/octet-stream',file=new File([data],filename,{type});
 if(pad&&navigator.canShare?.({files:[file]}))return new Promise((ok,no)=>{const d=document.createElement('dialog');d.className='shr';d.innerHTML='<p></p><button class="main">共有・保存する</button><button>やめる</button>';d.firstChild.textContent=`「${filename}」ができました。`;const[go,x]=d.querySelectorAll('button');let done=false;const end=f=>{if(done)return;done=true;d.close();d.remove();f()};
  go.onclick=async()=>{go.disabled=true;try{await navigator.share({files:[file]});end(ok)}catch(e){if(e?.name==='AbortError'){go.disabled=false;return}end(()=>{link(file);ok()})}};x.onclick=()=>end(()=>no({code:'declined'}));d.oncancel=e=>{e.preventDefault();x.click()};document.body.append(d);d.showModal();go.focus()});
 link(file)};
const link=f=>{const u=URL.createObjectURL(f),a=document.createElement('a');a.href=u;a.download=f.name;document.body.append(a);a.click();a.remove();setTimeout(()=>URL.revokeObjectURL(u),60000)};
window.claude={use:async n=>({db,assets,user:{isOwner:async()=>true},downloads:{save}})[n]??null};
window.nuriServer={seat,poke:()=>poke?.(),leave:()=>fetch('api.php?a=leave&id='+cid,{method:'POST',keepalive:true,headers:{'X-Nuri':'1',...V}}).catch(()=>{}),history:id=>api('a=history&id='+E(id)),restore:async(id,at)=>{const r=await api('a=restore&id='+E(id)+'&at='+at,'');poke?.();return r},logout(){const f=document.createElement('form');f.method='post';f.innerHTML='<input name="out" value="1">';document.body.append(f);f.submit()}};
}
