import { defineConfig } from 'vite';

export default defineConfig({
  server: {
    // разрешаем вход с вашего публичного ngrok-домена
    allowedHosts: [
      'https://ab2692b6539f.ngrok-free.app',   // точное имя
      // или регуляркой (если домен меняется):
      // /.*\.ngrok-free\.app$/
    ],
    // (опционально) если фронт нужен извне:
    host: true,
    // прокси ниже
    proxy: {
      '/webhook': {
        target: 'http://localhost:3000', // ваш Express
        changeOrigin: true,
        // чтобы путь не переписывался:
        // rewrite: (p) => p,  // по умолчанию и так не переписывается
      }
    }
  }
});
