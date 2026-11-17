import preact from '@preact/preset-vite'
import { defineConfig, loadEnv } from 'vite'

// Proxy: the front and both APIs share one origin (needed to expose everything through a
// single tunnel, e.g. ngrok). With VITE_API_URL=/identity/api/v1 and
// VITE_COMMERCE_API_URL=/commerce/api/v1 the browser only talks to this server:
//   /identity/... -> Identity (VITE_PROXY_IDENTITY, default dev :8000)
//   /commerce/... -> Commerce (VITE_PROXY_COMMERCE, default dev :8001)
function apiProxy(env) {
  const route = (prefix, target) => ({
    target,
    changeOrigin: true,
    xfwd: true,
    rewrite: (path) => path.replace(new RegExp(`^${prefix}`), ''),
  })

  return {
    '/identity': route('/identity', env.VITE_PROXY_IDENTITY || 'http://localhost:8000'),
    '/commerce': route('/commerce', env.VITE_PROXY_COMMERCE || 'http://localhost:8001'),
  }
}

// https://vite.dev/config/
export default defineConfig(({ mode }) => {
  const env = loadEnv(mode, process.cwd(), 'VITE_')
  const proxy = apiProxy(env)
  // Public tunnel domains allowed to reach the dev/preview server.
  const allowedHosts = ['.ngrok-free.dev', '.ngrok-free.app', '.ngrok.app']

  return {
    plugins: [preact()],
    server: { proxy, allowedHosts },
    preview: { proxy, allowedHosts },
  }
})
