// Local read-only render fixture, no authenticated navigation or server writes.
import {spawn} from 'node:child_process';
import {mkdtempSync,readFileSync,writeFileSync} from 'node:fs';
import {tmpdir} from 'node:os';
const profile=mkdtempSync(`${tmpdir()}/shrinkage-browser-`);
const browser=spawn('google-chrome',['--headless','--no-sandbox','--disable-gpu','--disable-dev-shm-usage','--no-first-run','--allow-file-access-from-files','--remote-debugging-port=0',`--user-data-dir=${profile}`,'about:blank'],{stdio:'ignore'});
const sleep=ms=>new Promise(r=>setTimeout(r,ms));let socket,seq=0;const pending=new Map(),errors=[];
try {
  let port;for(let n=0;n<100;n++){try{port=readFileSync(`${profile}/DevToolsActivePort`,'utf8').split('\n')[0];break;}catch{}await sleep(100);}
  if(!port)throw new Error('Browser not available');
  const pages=await(await fetch(`http://127.0.0.1:${port}/json/list`)).json();socket=new WebSocket(pages.find(p=>p.type==='page').webSocketDebuggerUrl);
  await new Promise((resolve,reject)=>{socket.onopen=resolve;socket.onerror=reject;});
  socket.onmessage=e=>{const m=JSON.parse(e.data);if(m.method==='Runtime.exceptionThrown')errors.push(m.params);const p=pending.get(m.id);if(p){pending.delete(m.id);clearTimeout(p.timer);m.error?p.reject(new Error(JSON.stringify(m.error))):p.resolve(m.result);}};
  const call=(method,params={})=>new Promise((resolve,reject)=>{const id=++seq;const timer=setTimeout(()=>reject(new Error('CDP timeout')),10000);pending.set(id,{resolve,reject,timer});socket.send(JSON.stringify({id,method,params}));});
  const evaluate=async expression=>{const r=await call('Runtime.evaluate',{expression,returnByValue:true});if(r.exceptionDetails)throw new Error(JSON.stringify(r.exceptionDetails));return r.result.value;};
  const assert=async(expr,label)=>{if(!await evaluate(expr))throw new Error(label);console.log('PASS: '+label);};
  await call('Runtime.enable');await call('Page.enable');await call('Emulation.setDeviceMetricsOverride',{width:1440,height:1000,deviceScaleFactor:1,mobile:false});
  await call('Page.navigate',{url:'file:///tmp/finance-shrinkage-preview.html'});await sleep(400);
  await assert(`document.querySelector('form').checkValidity()`,'date/filter form valid');
  await assert(`document.querySelector('.sh-table tbody').textContent.includes('FRESH MILK') && document.querySelector('#detail')!==null`,'actual report and source drilldown render');
  await assert(`new URL(document.querySelectorAll('.sh-tabs a')[1].href).searchParams.get('domain')==='COMPONENT'`,'component tab preserves query filters and switches domain');
  await assert(`document.documentElement.scrollWidth<=window.innerWidth+1`,'desktop overflow confined to tables');
  await evaluate(`document.querySelector('#detail .sh-table-wrap').scrollTop=250`);
  await assert(`Math.abs(document.querySelector('#detail th').getBoundingClientRect().top-document.querySelector('#detail .sh-table-wrap').getBoundingClientRect().top)<4`,'detail header stays frozen in Chrome');
  let shot=await call('Page.captureScreenshot',{format:'png'});writeFileSync('/tmp/finance-shrinkage-desktop.png',Buffer.from(shot.data,'base64'));
  await call('Emulation.setDeviceMetricsOverride',{width:390,height:844,deviceScaleFactor:1,mobile:true});await sleep(150);
  await assert(`document.documentElement.scrollWidth<=window.innerWidth+1 && window.innerWidth===390`,'390px mobile has no body horizontal overflow');
  await assert(`getComputedStyle(document.querySelector('.sh-hero h1')).color==='rgb(255, 255, 255)'`,'hero title high contrast');
  shot=await call('Page.captureScreenshot',{format:'png'});writeFileSync('/tmp/finance-shrinkage-mobile.png',Buffer.from(shot.data,'base64'));
  if(errors.length)throw new Error(JSON.stringify(errors));console.log('PASS: no browser exceptions');await call('Browser.close').catch(()=>{});
} finally {socket?.close();browser.kill('SIGTERM');}
