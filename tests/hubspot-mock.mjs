// A tiny stand-in for HubSpot's contacts API, used only by the tests. Listens on a free local port.
import { createServer } from 'node:http';

export async function startMock() {
  const contacts = new Map();
  const log = [];
  let nextId = 500;
  const state = { down: false };
  // A contact that was in the account before the demo ever ran.
  contacts.set('101', { email: 'already.here@example.com', firstname: 'Pre', lastname: 'Existing', phone: '+12085550111' });

  const base = '/crm/objects/2026-09/contacts';
  const server = createServer((req, res) => {
    let raw = '';
    req.on('data', (c) => (raw += c));
    req.on('end', () => {
      const url = new URL(req.url, 'http://mock');
      const body = raw ? JSON.parse(raw) : null;
      const id = url.pathname.startsWith(base + '/') ? decodeURIComponent(url.pathname.slice(base.length + 1)) : '';
      log.push({ method: req.method, path: url.pathname, query: url.search, id, auth: req.headers.authorization, body });
      const send = (code, json) => {
        res.writeHead(code, { 'content-type': 'application/json' });
        res.end(json ? JSON.stringify(json) : '');
      };
      if (state.down) return send(503, { message: 'down' });
      const byEmail = (email, skip) => [...contacts].find(([k, v]) => k !== skip && v.email === email)?.[0];
      if (req.method === 'POST' && url.pathname === base) {
        const dup = byEmail(body.properties.email);
        if (dup) return send(409, { message: `Contact already exists. Existing ID: ${dup}`, category: 'CONFLICT' });
        const newId = String(++nextId);
        contacts.set(newId, body.properties);
        return send(201, { id: newId });
      }
      if (req.method === 'PATCH' && id) {
        if (!contacts.has(id)) return send(404, { message: 'not found' });
        if (byEmail(body.properties.email, id)) return send(409, { message: 'email in use' });
        contacts.set(id, { ...contacts.get(id), ...body.properties });
        return send(200, { id });
      }
      if (req.method === 'DELETE' && id) {
        contacts.delete(id);
        return send(204);
      }
      send(400, { message: 'unexpected request' });
    });
  });
  await new Promise((r) => server.listen(0, '127.0.0.1', r));
  return { url: `http://127.0.0.1:${server.address().port}`, contacts, log, state, close: () => new Promise((r) => server.close(r)) };
}
