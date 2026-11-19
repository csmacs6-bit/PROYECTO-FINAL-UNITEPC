import { build } from 'esbuild'
import { parse, compileScript } from '@vue/compiler-sfc'
import { readFile } from 'node:fs/promises'
import { unlink } from 'node:fs/promises'
import { resolve, dirname, extname } from 'node:path'
import { createRequire } from 'node:module'

const root = process.cwd()
const localSnapshot = process.argv.includes('--local-records') ? resolve(root, '.transport-verification.json') : null
if (localSnapshot) process.env.TRANSPORT_VERIFY_SNAPSHOT = localSnapshot
try {
const result = await build({
  entryPoints: ['scripts/components.test.js'], bundle: true, platform: 'node', format: 'cjs', write: false,
  external: ['vue', '@vue/server-renderer'],
  plugins: [{
    name: 'vue-component-check',
    setup(build) {
      build.onResolve({ filter: /^(src|components)\// }, args => ({ path: resolve(root, 'frontend/src', args.path.replace(/^src\//, '') + (extname(args.path) ? '' : '.js')) }))
      build.onResolve({ filter: /^quasar$/ }, () => ({ path: 'quasar', namespace: 'test-stub' }))
      build.onResolve({ filter: /^vue-router$/ }, () => ({ path: 'router', namespace: 'test-stub' }))
      build.onLoad({ filter: /.*/, namespace: 'test-stub' }, args => ({ contents: args.path === 'quasar' ? 'export const useQuasar = () => ({ notify() {}, dialog() { return { onOk() {} } } })' : 'export const useRoute = () => ({ meta: { moduleKey: "viajes" } })', loader: 'js' }))
      build.onLoad({ filter: /\.vue$/ }, async args => {
        const { descriptor, errors } = parse(await readFile(args.path, 'utf8'), { filename: args.path })
        if (errors.length) throw errors[0]
        const script = compileScript(descriptor, { id: args.path, inlineTemplate: true })
        return { contents: script.content, loader: 'js', resolveDir: dirname(args.path) }
      })
    },
  }],
})
const bundle = { exports: {} }
new Function('require', 'module', 'exports', result.outputFiles[0].text)(createRequire(import.meta.url), bundle, bundle.exports)
await bundle.exports.default
} finally {
  if (localSnapshot) await unlink(localSnapshot)
}
