import { build } from 'esbuild'
import { createRequire } from 'node:module'

const result = await build({ entryPoints: ['scripts/analytics.test.js'], bundle: true, platform: 'node', format: 'cjs', write: false, external: ['vue'] })
new Function('require', result.outputFiles[0].text)(createRequire(import.meta.url))
