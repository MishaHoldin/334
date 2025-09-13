import express from 'express';
import dotenv from 'dotenv';

dotenv.config();
const app = express();
const PORT = process.env.PORT || 3000;
const SHARED_SECRET = process.env.SHARED_SECRET; // придумайте строку и задайте в .env

app.use(express.json()); // парсим JSON

app.post('/webhook', (req, res) => {
  // простая проверка секрета из тела
  const ok = req.body && req.body.secret && req.body.secret === SHARED_SECRET;
  if (!ok) return res.status(401).json({ ok: false, error: 'invalid secret' });

  // тут ваша логика обработки
  console.log('✅ Got payload from Apps Script:', JSON.stringify(req.body, null, 2));

  // отвечаем быстро
  res.json({ ok: true });
});

app.get('/', (_req, res) => res.send('OK'));

app.listen(PORT, () => {
  console.log(`Server listening on http://localhost:${PORT}`);
});
