/** Proposed public POS API client. Confirm routes, payloads, auth and CORS with POS team before use.
 * No secret tokens belong in browser code. No requests are issued in the demo. */
export function createPosClient(baseURL, fetcher=fetch) {
  const base=baseURL.replace(/\/$/, '');
  async function request(path,{method='GET',body,signal,idempotencyKey}={}) {
    const response=await fetcher(base+path,{method,signal,credentials:'include',headers:{Accept:'application/json',...(body?{'Content-Type':'application/json'}:{}),...(idempotencyKey?{'Idempotency-Key':idempotencyKey}:{})},...(body?{body:JSON.stringify(body)}:{})});
    if(!response.ok)throw new Error(`POS API request failed (${response.status})`);
    return response.status===204?null:response.json();
  }
  const get=(path,params={})=>request(path+'?'+new URLSearchParams(params));
  const post=(path,body,key)=>request(path,{method:'POST',body,idempotencyKey:key});
  return {
    catalogue:params=>get('/catalogue',params),
    product:id=>request('/catalogue/'+encodeURIComponent(id)),
    availability:params=>get('/availability',params),
    branches:()=>request('/branches'),
    repairServices:params=>get('/repair/services',params),
    repairQuote:body=>post('/repair/quotes',body),
    repairBooking:(body,key)=>post('/repair/bookings',body,key),
    tradeInQuote:body=>post('/trade-in/quotes',body),
    tradeInOrder:(body,key)=>post('/trade-in/orders',body,key),
    validateBasket:body=>post('/basket/validate',body),
    createOrder:(body,key)=>post('/orders',body,key),
    paymentSession:(body,key)=>post('/payments/session',body,key),
    account:()=>request('/account'),
    orders:()=>request('/account/orders'),
  };
}
