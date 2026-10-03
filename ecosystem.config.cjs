// PM2 process file for a VPS: `pm2 start ecosystem.config.cjs`
// One process runs the dashboard, the capture API and the capture worker.
module.exports = {
  apps: [
    {
      name: "sitemirror",
      cwd: __dirname,
      script: "node_modules/next/dist/bin/next",
      args: "start -p 3000",
      env: { NODE_ENV: "production" },
      max_memory_restart: "1800M",
      kill_timeout: 10000,
      time: true,
    },
  ],
};
