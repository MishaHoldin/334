import express from 'express';
import dotenv from 'dotenv';
import getRawBody from 'raw-body';
import crypto from 'crypto';

dotenv.config();

const app = express();
const PORT = process.env.PORT || 3000;
const VERIFY_TOKEN = process.env.VERIFY_TOKEN;
const APP_SECRET   = process.env.APP_SECRET;

// --- сырой body для верификации подписи ---
app.use(async (req, res, next) => {
  try {
    if (req.method === 'POST' && req.url.startsWith('/webhook')) {
      req.rawBody = await getRawBody(req);
      // попытаемся распарсить JSON, но если не JSON — просто оставим raw
      try {
        req.body = JSON.parse(req.rawBody.toString('utf8'));
      } catch {
        req.body = null;
      }
    }
    next();
  } catch (e) {
    next(e);
  }
});

// --- верификация подписей от Meta (опционально, но рекомендуется) ---
function verifySignature(req) {
  if (!APP_SECRET) return true; // если секрет не задан — не валидируем
  const signature = req.get('x-hub-signature-256') || '';
  const expected =
    'sha256=' +
    crypto.createHmac('sha256', APP_SECRET).update(req.rawBody || '').digest('hex');
  return crypto.timingSafeEqual(Buffer.from(signature), Buffer.from(expected));
}

// --- GET /webhook — коллбек для первичной верификации ---
app.get('/webhook', (req, res) => {
  const mode = req.query['hub.mode'];
  const token = req.query['hub.verify_token'];
  const challenge = req.query['hub.challenge'];

  if (mode === 'subscribe' && token === VERIFY_TOKEN) {
    console.log('[VERIFY] Webhook verified.');
    return res.status(200).send(challenge);
  } else {
    console.warn('[VERIFY] Verification failed.', { mode, tokenProvided: !!token });
    return res.sendStatus(403);
  }
});

// --- POST /webhook — получаем события ---
app.post('/webhook', (req, res) => {
  if (!verifySignature(req)) {
    console.warn('[SIGNATURE] Invalid X-Hub-Signature-256.');
    return res.sendStatus(401);
  }

  // Логируем максимально прозрачно
  console.log('--- Incoming FB Webhook ---');
  console.log('[Headers]:', JSON.stringify(req.headers, null, 2));

  if (req.body) {
    console.log('[Body JSON]:', JSON.stringify(req.body, null, 2));
  } else {
    console.log('[Body RAW]:', (req.rawBody || Buffer.alloc(0)).toString('utf8'));
  }
  console.log('---------------------------');

  // Важно: FB ждёт 200/OK быстро. Детальную обработку делайте асинхронно.
  res.status(200).send('EVENT_RECEIVED');
});

// healthcheck (удобно для ngrok/мониторинга)
app.get('/', (_req, res) => res.send('OK'));

app.use((err, _req, res, _next) => {
  console.error('[ERROR]', err);
  res.status(500).send('Internal Server Error');
});

app.listen(PORT, () => {
  console.log(`Server listening on http://localhost:${PORT}`);
  console.log('Webhook endpoint: GET/POST /webhook');
});
