'use strict';

// Shared helpers. Each shop has its own POS address (pos.<their domain>), so the address is part of the connection.
const base = (bundle) => {
  const raw = String((bundle.authData && bundle.authData.pos_url) || '').trim().replace(/\/+$/, '');
  let url;
  try { url = new URL(raw); } catch (e) { url = null; }
  if (!url || url.protocol !== 'https:' || url.username || url.password || url.pathname !== '/' && url.pathname !== '') {
    throw new Error('Enter your POS address as https:// and the host only, for example https://pos.yourshop.co.uk');
  }
  return `https://${url.host}/api/zapier/v1`;
};

const addApiKey = (request, z, bundle) => {
  if (bundle.authData && bundle.authData.api_key) {
    request.headers = request.headers || {};
    request.headers.Authorization = `Bearer ${bundle.authData.api_key}`;
    request.headers.Accept = 'application/json';
  }
  return request;
};

const handleErrors = (response, z) => {
  if (response.status === 401) {
    throw new z.errors.Error('Repair Access refused the API key. Make a new Zapier key in POS > Integrations.', 'AuthenticationError', 401);
  }
  if (response.status >= 400) {
    const message = (response.data && response.data.error) || `Repair Access answered ${response.status}`;
    throw new z.errors.Error(message, 'ApiError', response.status);
  }
  return response;
};

module.exports = { base, addApiKey, handleErrors };
