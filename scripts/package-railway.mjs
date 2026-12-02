import fs from 'node:fs'
import path from 'node:path'
import { fileURLToPath } from 'node:url'

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..')
const target = path.join(root, '.deploy', `package-${Date.now()}`)
fs.mkdirSync(target, { recursive: true })
const excluded = new Set(['node_modules', 'vendor', '.quasar', 'dist', '.git'])
const filter = source => {
  const name = path.basename(source)
  const normalized = source.replaceAll('\\', '/')
  return !excluded.has(name) && !name.startsWith('.env') && !/\.sqlite(?:-|$)/.test(name)
    && !/\/(?:bootstrap\/cache|storage\/(?:logs|framework\/(?:cache\/data|sessions|views)))\//.test(normalized)
    && name !== 'initial-data.enc' && !normalized.includes('/storage/app/private/backups/')
}
for (const file of ['Dockerfile', '.dockerignore', '.railwayignore', 'package.json', 'package-lock.json', 'quasar.config.js', 'index.html']) {
  fs.copyFileSync(path.join(root, file), path.join(target, file))
}
for (const directory of ['backend', 'frontend', 'shared', 'deploy']) {
  fs.cpSync(path.join(root, directory), path.join(target, directory), { recursive: true, filter })
}
console.log(target)
