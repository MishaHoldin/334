import express from 'express';
import dotenv from 'dotenv';

dotenv.config();
const app = express();
const PORT = process.env.PORT || 3000;
const SHARED_SECRET = process.env.SHARED_SECRET; // придумайте строку и задайте в .env

app.use(express.json()); // парсим JSON

app.post('/webhook', (req, res) => {
  console.log('⇢ /webhook hit', req.headers['content-type'], JSON.stringify(req.body));
  const ok = req.body && req.body.secret && req.body.secret === SHARED_SECRET;
  if (!ok) {
    console.log('✖ invalid secret. Expected set?', Boolean(SHARED_SECRET), 'got:', req.body && req.body.secret);
    return res.status(401).json({ ok: false, error: 'invalid secret' });
  }
  console.log('✅ Got payload from Apps Script:', JSON.stringify(req.body, null, 2));
  res.json({ ok: true });
});

app.get('/', (_req, res) => res.send('OK'));

app.listen(PORT, () => {
  console.log(`Server listening on http://localhost:${PORT}`);
});
