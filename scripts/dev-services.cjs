const fs = require('fs')
const path = require('path')
const net = require('net')
const http = require('http')
const { spawn } = require('child_process')

function projectRoot() {
  let directory = process.cwd()
  while (!fs.existsSync(path.join(directory, 'backend', 'artisan'))) {
    const parent = path.dirname(directory)
    if (parent === directory) throw new Error('Ejecuta quasar dev desde el proyecto o su carpeta frontend.')
    directory = parent
  }
  return directory
}

function setting(contents, key, fallback) {
  const match = contents.match(new RegExp(`^${key}\\s*=\\s*(.*)$`, 'm'))
  return match ? match[1].trim().replace(/^(['"])(.*)\1$/, '$2') : fallback
}

function listening(host, port) {
  return new Promise(resolve => {
    const socket = net.connect({ host, port })
    const finish = value => { socket.destroy(); resolve(value) }
    socket.once('connect', () => finish(true))
    socket.once('error', () => finish(false))
    socket.setTimeout(500, () => finish(false))
  })
}

async function waitFor(check, failure, timeout = 15000) {
  const deadline = Date.now() + timeout
  while (Date.now() < deadline) {
    if (failure()) throw new Error(failure())
    if (await check()) return
    await new Promise(resolve => setTimeout(resolve, 200))
  }
  throw new Error('No se pudo iniciar el servicio. Revisa el mensaje anterior y vuelve a ejecutar quasar dev.')
}

async function ensureDatabase(root) {
  const envFile = path.join(root, 'backend', '.env')
  if (!fs.existsSync(envFile)) throw new Error('Falta backend/.env. Configura la conexión a la base de datos antes de iniciar.')
  const contents = fs.readFileSync(envFile, 'utf8')
  const connection = process.env.DB_CONNECTION || setting(contents, 'DB_CONNECTION', 'sqlite')
  if (!['mysql', 'mariadb'].includes(connection)) return
  const host = process.env.DB_HOST || setting(contents, 'DB_HOST', '127.0.0.1')
  const port = Number(process.env.DB_PORT || setting(contents, 'DB_PORT', '3306'))
  if (await listening(host, port)) {
    console.log(`[Transportes] MySQL disponible en ${host}:${port}.`)
    return
  }
  const xampp = process.env.XAMPP_HOME || 'C:\\xampp'
  const executable = path.join(xampp, 'mysql', 'bin', 'mysqld.exe')
  const config = path.join(xampp, 'mysql', 'bin', 'my.ini')
  if (process.platform !== 'win32' || !['localhost', '127.0.0.1', '::1'].includes(host) || !fs.existsSync(executable) || !fs.existsSync(config)) {
    throw new Error(`Inicia MySQL en ${host}:${port} y vuelve a ejecutar quasar dev.`)
  }
  console.log('[Transportes] Iniciando MySQL de XAMPP con su configuración existente...')
  const child = spawn(executable, [`--defaults-file=${config}`, '--standalone'], { cwd: xampp, windowsHide: true, detached: true, stdio: 'ignore' })
  let failure = ''
  child.once('error', error => { failure = `No se pudo iniciar MySQL: ${error.message}` })
  child.once('exit', code => { failure = `MySQL se detuvo (${code}). Revisa el registro de XAMPP.` })
  await waitFor(() => listening(host, port), () => failure)
  // MySQL remains available to XAMPP and other projects after Quasar is closed.
  child.unref()
}

function availablePort() {
  return new Promise((resolve, reject) => {
    const server = net.createServer()
    server.once('error', reject)
    server.listen(0, '127.0.0.1', () => {
      const port = server.address().port
      server.close(error => error ? reject(error) : resolve(port))
    })
  })
}

function healthy(url) {
  return new Promise(resolve => {
    const request = http.get(`${url}/up`, response => { response.resume(); resolve(response.statusCode === 200) })
    request.once('error', () => resolve(false))
    request.setTimeout(10000, () => { request.destroy(); resolve(false) })
  })
}

async function beforeDev({ quasarConf }) {
  const root = projectRoot()
  await ensureDatabase(root)
  const port = await availablePort()
  const url = `http://127.0.0.1:${port}`
  const router = path.join(root, 'backend', 'vendor', 'laravel', 'framework', 'src', 'Illuminate', 'Foundation', 'resources', 'server.php')
  if (!fs.existsSync(router)) throw new Error('Faltan las dependencias de Laravel. Ejecuta composer install en backend.')
  const child = spawn(process.env.PHP_BINARY || 'php', ['-S', `127.0.0.1:${port}`, router], { cwd: path.join(root, 'backend', 'public'), windowsHide: true, stdio: ['ignore', 'inherit', 'inherit'] })
  let failure = ''
  child.once('error', error => { failure = `No se pudo iniciar PHP: ${error.message}. Comprueba que PHP esté instalado.` })
  child.once('exit', code => { failure = `El servidor de Laravel se detuvo (${code}).` })
  const cleanup = () => { if (child.exitCode === null && !child.killed) child.kill() }
  process.once('exit', cleanup)
  process.once('SIGINT', () => { cleanup(); process.exit(0) })
  process.once('SIGTERM', () => { cleanup(); process.exit(0) })
  try {
    await waitFor(() => healthy(url), () => failure, 30000)
  } catch (error) {
    cleanup()
    throw error
  }
  process.env.TRANSPORT_QUASAR_BACKEND_PORT = String(port)
  quasarConf.devServer.proxy['/api'].target = url
  console.log(`[Transportes] Laravel disponible. Quasar enviará /api a ${url}.`)
}

module.exports = { beforeDev }
