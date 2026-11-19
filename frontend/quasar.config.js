/* eslint-env node */
const { configure } = require('quasar/wrappers')
const path = require('path')
const { beforeDev } = require('../scripts/dev-services.cjs')

module.exports = configure(() => ({
  boot: [],
  css: ['app.scss'],
  extras: ['material-icons'],
  build: {
    beforeDev,
    vueRouterMode: 'history',
    extendViteConf(viteConf) {
      // Dependencies can resolve from the parent project's node_modules.
      // Allow their icon assets without exposing other parent directories.
      viteConf.server = viteConf.server || {}
      viteConf.server.fs = viteConf.server.fs || {}
      viteConf.server.fs.allow = [
        ...(viteConf.server.fs.allow || [__dirname]),
        path.dirname(require.resolve('@quasar/extras/package.json')),
      ]
    },
  },
  devServer: {
    host: '127.0.0.1',
    port: 9000,
    open: true,
    proxy: { '/api': { target: `http://127.0.0.1:${process.env.TRANSPORT_QUASAR_BACKEND_PORT || 8000}`, changeOrigin: true } },
  },
  framework: {
    config: {},
    plugins: ['Notify', 'Dialog'],
  },
}))
