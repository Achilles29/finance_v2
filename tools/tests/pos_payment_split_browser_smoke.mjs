// Local read-only render fixture, no authenticated navigation or server writes.
import {spawn} from 'node:child_process';
import {mkdtempSync,readFileSync,writeFileSync} from 'node:fs';
import {tmpdir} from 'node:os';
const profile=mkdtempSync(`${tmpdir()}/payment-split-browser-`);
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

  const waitFor=async(expr)=>{for(let n=0;n<100;n++){if(await evaluate(expr))return;await sleep(100);}throw new Error('Timed out: '+expr);};
  const set=async(id,value)=>evaluate(`(()=>{const e=document.getElementById('${id}');e.value='${value}';e.dispatchEvent(new Event('input',{bubbles:true}));})()`);
  await call('Runtime.enable');await call('Page.enable');
  await call('Emulation.setDeviceMetricsOverride',{width:1440,height:1000,deviceScaleFactor:1,mobile:false});
  await call('Page.navigate',{url:'file:///tmp/finance-pos-payment-split.html'});
  await waitFor(`!!document.querySelector('.btn-paid-detail')`);
  await evaluate(`document.querySelector('.btn-paid-detail').click()`);
  await waitFor(`document.querySelector('#paidDetailModal.show') || document.querySelector('.js-edit-payment-line')`);
  await sleep(400);await evaluate(`document.querySelector('.js-edit-payment-line').click()`);
  await waitFor(`document.querySelector('#paymentMethodEditModal').classList.contains('show')`);
  await assert(`document.querySelectorAll('[data-split-row]').length===1 && document.querySelector('#split-amount-0').value==='100000'`,'existing tender prefilled');
  await assert(`!document.querySelector('#btn-save-payment-method').disabled`,'unchanged total valid');
  await set('split-amount-0','40000');
  await assert(`document.querySelector('#btn-save-payment-method').disabled`,'incomplete allocation blocks save');
  await evaluate(`document.querySelector('#payment_edit_add').click()`);
  await assert(`document.querySelector('#split-amount-1').value==='60000'`,'new method defaults to remaining amount');
  await set('split-method-1','2');
  await assert(`!document.querySelector('#btn-save-payment-method').disabled && document.querySelector('[data-split-account="1"]').textContent.includes('Bank QRIS')`,'split and bank preview valid');
  await set('split-amount-1','60001');
  await assert(`document.querySelector('#btn-save-payment-method').disabled`,'over-allocation blocked');
  await set('split-amount-1','60000');
  await set('split-ref-1','REF-TEST');
  await sleep(600);
  let shot=await call('Page.captureScreenshot',{format:'png'});writeFileSync('/tmp/finance-pos-payment-split-desktop.png',Buffer.from(shot.data,'base64'));
  await call('Emulation.setDeviceMetricsOverride',{width:390,height:844,deviceScaleFactor:1,mobile:true});await sleep(400);
  await assert(`document.querySelector('#paymentMethodEditModal .modal-content').getBoundingClientRect().width<=390 && document.querySelector('#paymentMethodEditModal .modal-body').scrollWidth<=document.querySelector('#paymentMethodEditModal .modal-body').clientWidth+1`,'mobile editor fits without horizontal overflow');
  await evaluate(`document.querySelector('[data-remove-split="1"]').click()`);
  await assert(`document.querySelectorAll('[data-split-row]').length===1 && document.querySelector('#btn-save-payment-method').disabled`,'remove method revalidates total');
  await evaluate(`document.querySelector('#payment_edit_add').click()`);await set('split-method-1','2');
  await evaluate(`document.querySelector('#btn-save-payment-method').click();document.querySelector('#btn-save-payment-method').click()`);
  await waitFor(`window.mockRequests.length===1 && !document.querySelector('#paymentMethodEditModal').classList.contains('show')`);
  await assert(`window.mockRequests.length===1 && window.mockRequests[0].options.headers['X-Pos-Transaction-CSRF']==='a'.repeat(64)`,'one CSRF-protected request despite double click');
  await assert(`JSON.parse(new URLSearchParams(window.mockRequests[0].options.body).get('payment_lines')).length===2 && new URLSearchParams(window.mockRequests[0].options.body).get('expected_amount')==='100000'`,'split payload carries allocation and stale-data guard');
  await assert(`document.querySelectorAll('#paid_detail_payment_history [data-payment-line-row]').length===2 && document.querySelector('#paid_detail_payment_history').textContent.includes('QRIS')`,'all new payment methods displayed immediately');
  await assert(`window.mockAlerts.length===0`,'no UI errors');
  if(errors.length)throw new Error(JSON.stringify(errors));console.log('PASS: browser payment split fixture; no live submissions');
  await call('Browser.close').catch(()=>{});
} finally {socket?.close();browser.kill('SIGTERM');}
