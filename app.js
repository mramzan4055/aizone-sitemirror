import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { spawn } from 'node:child_process';
import { existsSync } from 'node:fs';
import net from 'node:net';
import { startProdServer } from 'vinext/server/prod-server';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const port = process.env.PORT ? parseInt(process.env.PORT, 10) : 3000;
const host = process.env.HOST || '0.0.0.0';

// Check if port 4010 is already listening; if not, spawn capture API
function isPortInUse(p) {
  return new Promise((resolve) => {
    const tester = net.createServer()
      .once('error', (err) => resolve(err.code === 'EADDRINUSE'))
      .once('listening', () => tester.once('close', () => resolve(false)).close())
      .listen(p, '127.0.0.1');
  });
}

const captureServerScript = path.join(__dirname, 'capture-service', 'src', 'server.mjs');
if (existsSync(captureServerScript) && !process.env.DISABLE_CAPTURE_API && !process.env.CAPTURE_SERVICE_URL && !process.env.VERCEL) {
  try {
    const inUse = await isPortInUse(4010);
    if (!inUse) {
      const captureEnvFile = path.join(__dirname, 'capture-service', '.env');
      const args = existsSync(captureEnvFile)
        ? [`--env-file=${captureEnvFile}`, captureServerScript]
        : ['--env-file-if-exists=.env', captureServerScript];
      const child = spawn(process.execPath, args, {
        cwd: path.join(__dirname, 'capture-service'),
        stdio: 'inherit'
      });
      child.on('error', (err) => console.warn('Capture API spawn notice:', err.message));
    }
  } catch (err) {
    console.warn('Could not start capture API process:', err.message);
  }
}

console.log(`Starting AiZone SiteMirror on ${host}:${port}...`);

const result = await startProdServer({
  port,
  host,
  outDir: path.resolve(__dirname, 'dist')
});

export default result.server;
