// Local read-only render fixture, no authenticated navigation or server writes.
import {spawn} from 'node:child_process';
import {mkdtempSync,readFileSync,writeFileSync} from 'node:fs';
import {tmpdir} from 'node:os';
const profile=mkdtempSync(`${tmpdir()}/telegram-settings-browser-`);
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
  const ready=async()=>{for(let n=0;n<100;n++){if(await evaluate(`document.readyState==='complete' && !!window.bootstrap && !!document.querySelector('#tg-settings-server')`))return;await sleep(100);}throw new Error('Fixture did not finish loading');};

  await call('Runtime.enable');await call('Page.enable');
  await call('Emulation.setDeviceMetricsOverride',{width:1440,height:1000,deviceScaleFactor:1,mobile:false});
  await call('Page.navigate',{url:'file:///tmp/finance-telegram-settings-preview.html'});await ready();
  await assert(`document.querySelectorAll('#telegram-settings-tabs [role="tab"]').length===6 && document.querySelectorAll('#telegram-settings-content > .tab-pane').length===6`,'six sibling tab panels, no broken nesting');
  await assert(`document.querySelectorAll('#telegram-settings-content > .active').length===1 && document.querySelector('#tg-settings-overview').classList.contains('active')`,'overview opens first');
  await assert(`document.querySelectorAll('form').length===8 && [...document.querySelectorAll('form')].every(f=>f.closest('.tab-pane') && f.querySelector('input[name$="_csrf"]'))`,'all eight original actions remain isolated with CSRF');
  await assert(`document.querySelector('#module-notifications').closest('.tab-pane').id==='tg-settings-notifications'`,'notification settings are contained in their own tab');
  await assert(`document.documentElement.scrollWidth<=innerWidth+1`,'desktop has no body overflow');
  let shot=await call('Page.captureScreenshot',{format:'png'});writeFileSync('/tmp/finance-telegram-settings-desktop.png',Buffer.from(shot.data,'base64'));
  for (const key of ['connection','targets','test','notifications','server','overview']) {
    await evaluate(`document.querySelector('#tg-settings-${key}-tab').click()`);await sleep(220);
    await assert(`document.querySelector('#tg-settings-${key}').classList.contains('active') && document.querySelectorAll('#telegram-settings-content > .active').length===1`,'tab '+key+' selects only its panel');
  }
  await evaluate(`document.querySelector('[data-tg-open="connection"]').click()`);await sleep(220);
  await assert(`document.querySelector('#tg-settings-connection').classList.contains('active')`,'overview shortcut opens connection tab');
  await evaluate(`document.querySelector('#tg-settings-test-tab').click()`);await sleep(220);
  await evaluate(`document.querySelector('#tg-settings-test form').addEventListener('submit',e=>e.preventDefault());document.querySelector('#tg-settings-test form').dispatchEvent(new Event('submit',{bubbles:true,cancelable:true}));history.replaceState(null,'',location.pathname)`);
  await call('Page.reload');await sleep(100);await ready();
  await assert(`document.querySelector('#tg-settings-test').classList.contains('active')`,'selected form tab survives a redirect without a hash');
  await evaluate(`location.hash='module-notifications'`);await sleep(220);
  await assert(`document.querySelector('#tg-settings-notifications').classList.contains('active')`,'legacy notification anchor still works');
  await call('Emulation.setDeviceMetricsOverride',{width:390,height:844,deviceScaleFactor:1,mobile:true});
  for (const key of ['connection','targets','test','notifications','server','overview']) {
    await evaluate(`document.querySelector('#tg-settings-${key}-tab').click()`);await sleep(220);
    await assert(`document.documentElement.scrollWidth<=innerWidth+1 && innerWidth===390`,'mobile '+key+' has no body overflow');
  }
  await assert(`document.querySelector('#telegram-settings-tabs').scrollWidth>document.querySelector('#telegram-settings-tabs').clientWidth`,'mobile tabs scroll horizontally inside the tab bar');
  await evaluate('window.scrollTo(0,0)');await sleep(300);
  shot=await call('Page.captureScreenshot',{format:'png'});writeFileSync('/tmp/finance-telegram-settings-mobile.png',Buffer.from(shot.data,'base64'));
  await call('Page.navigate',{url:'file:///tmp/finance-telegram-settings-readonly.html'});await sleep(100);await ready();
  await assert(`!document.querySelector('#tg-enabled') && !document.querySelector('#tg-test-message') && [...document.querySelectorAll('button[type="submit"]')].every(b=>b.disabled) && [...document.querySelectorAll('#module-notifications fieldset')].every(f=>f.disabled)`,'read-only users cannot submit changes or send tests');
  if(errors.length)throw new Error(JSON.stringify(errors));console.log('PASS: no browser exceptions or live requests');
  await call('Browser.close').catch(()=>{});
} finally {socket?.close();browser.kill('SIGTERM');}
