import fs from 'node:fs/promises';
import path from 'node:path';

const root = path.resolve('..');
const targets = ['worker/src', 'worker/test', 'worker/deploy', 'docs'];
const ignoredFiles = new Set(['worker/src/verifySafety.js']);
const forbidden = [
  {
    id: 'no_wasabi_delete',
    pattern: /\b(DeleteObject(Command)?|DeleteObjects(Command)?|deleteObject|deleteObjects)\b/,
    allow: []
  },
  {
    id: 'no_active_ffmpeg_or_oracle',
    pattern: /\b(ffmpeg|ffprobe|Oracle|oracle|video-compression-worker)\b/,
    allow: [
      'docs/base44-bunny-video-migration-change-packet.md',
      'docs/video-bunny-migration-worker-deployment-notes.md'
    ]
  },
  {
    id: 'no_raw_secret_env_values',
    pattern: /\b(BASE44_WORKER_TOKEN|WASABI_SECRET_ACCESS_KEY|BUNNY_STREAM_API_KEY)\s*=\s*(?!<|replace-|backend-only|signed-|$)[A-Za-z0-9_./+=:-]{16,}/,
    allow: []
  }
];

const findings = [];
for (const target of targets) {
  for (const file of await listFiles(path.join(root, target))) {
    const rel = path.relative(root, file);
    if (ignoredFiles.has(rel)) continue;
    const text = await fs.readFile(file, 'utf8');
    const lines = text.split(/\r?\n/);
    lines.forEach((line, index) => {
      for (const rule of forbidden) {
        if (!rule.pattern.test(line)) continue;
        if (rule.allow.includes(rel)) continue;
        findings.push({ rule: rule.id, file: rel, line: index + 1 });
      }
    });
  }
}

if (findings.length) {
  console.error(JSON.stringify({ ok: false, findings }, null, 2));
  process.exit(1);
}

console.log(JSON.stringify({
  ok: true,
  checked_targets: targets,
  rules: forbidden.map((rule) => rule.id)
}));

async function listFiles(dir) {
  const entries = await fs.readdir(dir, { withFileTypes: true }).catch(() => []);
  const files = [];
  for (const entry of entries) {
    const full = path.join(dir, entry.name);
    if (entry.isDirectory()) {
      if (entry.name === 'node_modules') continue;
      files.push(...await listFiles(full));
    } else if (entry.isFile()) {
      files.push(full);
    }
  }
  return files;
}
