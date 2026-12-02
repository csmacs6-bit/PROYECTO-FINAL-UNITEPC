import assert from 'node:assert/strict'
import { chromium } from 'playwright'
import { createServer, request } from 'node:http'
import { spawn, spawnSync } from 'node:child_process'
import { randomBytes } from 'node:crypto'
import { mkdirSync, writeFileSync, readFileSync, existsSync } from 'node:fs'
import { resolve, extname } from 'node:path'

const root = process.cwd()
const run = resolve(root, '.verification', 'browser-' + Date.now())
mkdirSync(run, { recursive: true })
assert.ok(existsSync(resolve(root, 'dist/spa/index.html')), 'Run npm run build first')
const database = resolve(run, 'demo.sqlite')
writeFileSync(database, '')
const password = randomBytes(16).toString('hex')
const env = { ...process.env, APP_ENV: 'testing', APP_DEBUG: 'false', APP_KEY: 'base64:' + randomBytes(32).toString('base64'),
  APP_CONFIG_CACHE: resolve(run, 'config.php'), DB_CONNECTION: 'sqlite', DB_DATABASE: database, DB_URL: '',
  CACHE_STORE: 'array', SESSION_DRIVER: 'file', QUEUE_CONNECTION: 'sync', PUBLIC_REGISTRATION: 'false',
  DEMO_PASSWORD: password, PROTRACK_SHARE_URL: '', PROTRACK_ACCOUNT: '', PROTRACK_PASSWORD: '', PROTRACK_IMEI: '' }
const php = process.env.PHP_BINARY || 'php'
function artisan(args) {
  const result = spawnSync(php, ['artisan', ...args], { cwd: resolve(root, 'backend'), env, encoding: 'utf8', windowsHide: true })
  assert.equal(result.status, 0, result.stderr || result.stdout || result.error?.message)
}
artisan(['migrate', '--force'])
artisan(['db:seed', '--class=TransportDemoSeeder', '--force'])
// Use an ephemeral port and launch only this test's PHP process.
const probe = createServer()
await new Promise(r => probe.listen(0, '127.0.0.1', r))
const apiPort = probe.address().port
await new Promise(r => probe.close(r))
const backend = spawn(php, ['-S', '127.0.0.1:' + apiPort, '-t', '.', resolve(root, 'backend/vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php')], { cwd: resolve(root, 'backend/public'), env, windowsHide: true, stdio: ['ignore', 'pipe', 'pipe'] })
let backendLog = ''
backend.stdout.on('data', d => { backendLog += d })
backend.stderr.on('data', d => { backendLog += d })
const types = { '.html': 'text/html', '.js': 'text/javascript', '.css': 'text/css', '.png': 'image/png', '.woff': 'font/woff', '.woff2': 'font/woff2' }
const server = createServer((req, res) => {
  if (req.url.startsWith('/api/') || req.url === '/up') {
    const proxy = request({ hostname: '127.0.0.1', port: apiPort, path: req.url, method: req.method, headers: req.headers }, upstream => { res.writeHead(upstream.statusCode, upstream.headers); upstream.pipe(res) })
    proxy.on('error', () => { res.writeHead(502); res.end('Backend unavailable') })
    req.pipe(proxy)
    return
  }
  const path = new URL(req.url, 'http://localhost').pathname
  let file = resolve(root, 'dist/spa', '.' + path)
  if (!file.startsWith(resolve(root, 'dist/spa') + '\\') && !file.startsWith(resolve(root, 'dist/spa') + '/')) file = resolve(root, 'dist/spa/index.html')
  if (!extname(path)) file = resolve(root, 'dist/spa/index.html')
  try { const contents = readFileSync(file); res.writeHead(200, { 'Content-Type': types[extname(file)] || 'application/octet-stream' }); res.end(contents) }
  catch { res.writeHead(404); res.end() }
})
let browser
let page
const failures = []
try {
  await new Promise(r => server.listen(0, '127.0.0.1', r))
  const origin = 'http://127.0.0.1:' + server.address().port
  for (let attempt = 0; attempt < 60; attempt++) {
    try { if ((await fetch(origin + '/up')).ok) break } catch {}
    if (attempt === 59) throw new Error('Backend failed to start: ' + backendLog)
    await new Promise(r => setTimeout(r, 250))
  }
  browser = await chromium.launch({ channel: process.env.PLAYWRIGHT_CHANNEL || 'msedge', headless: true })
  const context = await browser.newContext({ viewport: { width: 1440, height: 1000 } })
  page = await context.newPage()
  page.on('pageerror', e => failures.push(e.message))
  page.on('response', response => { if (response.status() >= 400) console.log('HTTP', response.status(), new URL(response.url()).pathname) })
  async function login(username) {
    console.log('Checking login:', username)
    await page.goto(origin + '/login')
    await page.locator('input').nth(0).fill(username)
    await page.locator('input[type=password]').fill(password)
    await page.getByRole('button', { name: /Ingresar|Iniciar sesi/i }).click()
    await page.waitForURL(username === 'demo.admin' ? '**/dashboard' : '**/chofer/dashboard')
    await page.waitForLoadState('networkidle')
  }
  async function select(label, option) {
    const field = page.locator('.q-field').filter({ has: page.locator('.q-field__label').filter({ hasText: label }) }).last()
    await field.click()
    await page.getByRole('option').filter({ hasText: option }).first().click()
  }
  async function input(label, value) {
    await page.locator('.q-dialog .q-field').filter({ has: page.locator('.q-field__label').filter({ hasText: label }) }).locator('input, textarea').fill(value)
  }
  await login('demo.admin')
  await page.goto(origin + '/viajes')
  await page.getByRole('button', { name: 'Nuevo Viaje' }).click()
  await page.getByRole('button', { name: 'Guardar registro' }).click()
  await page.getByText('Este campo es obligatorio.').first().waitFor()
  await input('Descripción', 'Cemento de prueba final')
  await select('Empresa', 'COBOCE')
  await select('Camión', 'DEMO-001')
  await select('Conductor', 'Conductor de demostración')
  await input('Origen', 'Cochabamba')
  await input('Destino', 'La Paz')
  await input('Fecha de salida', '2026-12-01')
  await input('Flete (Bs)', '5000')
  await input('Disel', '1000')
  await input('Viaticos', '300')
  await page.getByRole('button', { name: 'Guardar registro' }).click()
  await page.locator('.q-dialog').waitFor({ state: 'hidden' })
  await page.reload()
  await page.getByText('Cemento de prueba final', { exact: true }).waitFor()
  await page.getByRole('button', { name: 'Entregué la carga de ida' }).click()
  await input('Fecha de entrega de ida', '2026-12-02')
  await page.getByRole('button', { name: 'Guardar entrega' }).click()
  await page.locator('.q-dialog').waitFor({ state: 'hidden' })
  await page.getByRole('button', { name: 'Registrar retorno' }).click()
  await select('Cliente del retorno', 'Cliente de retorno')
  await input('transportó de vuelta', 'Mercadería de retorno')
  await input('dónde volvió', 'La Paz')
  await input('Flete del retorno', '2500')
  await input('Fecha de regreso', '2026-12-02')
  await page.getByRole('button', { name: 'Guardar retorno y terminar' }).click()
  await page.locator('.q-dialog').waitFor({ state: 'hidden' })
  await page.getByText('Completado', { exact: true }).first().waitFor()
  await page.goto(origin + '/remisiones')
  await page.getByRole('button', { name: 'Registrar remisión', exact: true }).click()
  await select('Seleccionar viaje', 'Cemento de prueba final')
  await input('Número de remisión', 'FINAL-001')
  await page.getByRole('button', { name: 'Guardar', exact: true }).click()
  await page.locator('.q-dialog').waitFor({ state: 'hidden' })
  await Promise.all([page.waitForResponse(r => r.url().endsWith('/remision') && r.request().method() === 'PUT'), page.getByRole('checkbox', { name: 'Facturado', exact: true }).click()])
  await page.locator('[role=checkbox][aria-label=Facturado][aria-checked=true]').waitFor()
  await Promise.all([page.waitForResponse(r => r.url().endsWith('/remision') && r.request().method() === 'PUT'), page.getByRole('checkbox', { name: 'Cobrado', exact: true }).click()])
  await page.locator('[role=checkbox][aria-label=Cobrado][aria-checked=true]').waitFor()
  await page.reload()
  await page.getByText('FINAL-001', { exact: true }).waitFor()
  assert.ok(await page.getByRole('checkbox', { name: 'Cobrado', exact: true }).isChecked(), 'Collection persists')
  for (const route of ['dashboard', 'camiones', 'conductores', 'clientes', 'viajes', 'fletes', 'remisiones', 'combustible', 'mantenimiento', 'reportes', 'usuarios', 'gps']) {
    await page.goto(origin + '/' + route)
    await page.waitForLoadState('networkidle')
    assert.equal(await page.locator('.q-linear-progress__model--indeterminate').count(), 0, route + ' stays loading')
    assert.ok(await page.locator('h1').count(), route + ' heading missing')
    assert.ok(!await page.getByText('No se pudo conectar con el servidor.', { exact: false }).count(), route + ' API failed')
  }
  await page.goto(origin + '/reportes')
  await page.waitForLoadState('networkidle')
  await page.getByRole('tab', { name: 'Viajes y retornos' }).click()
  await page.getByText('Cemento de prueba final', { exact: true }).first().waitFor()
  await select('Período', 'Mensual')
  const monthInput = page.locator('input[type=month]')
  await monthInput.fill('2026-11')
  await page.getByText('No hay viajes para estos filtros.', { exact: false }).waitFor()
  await monthInput.fill('2026-12')
  await page.getByText('Cemento de prueba final', { exact: true }).first().waitFor()
  await select('Período', 'Todos')
  await page.waitForTimeout(400) // Let the tab transition finish before the visual capture.
  await page.screenshot({ path: resolve(run, 'reportes-escritorio.png'), fullPage: true })
  await page.evaluate(() => { window.print = () => {} })
  await page.getByRole('button', { name: 'Imprimir reporte / Guardar PDF' }).click()
  await page.locator('iframe[title="Impresión de reporte"]').waitFor({ state: 'attached' })
  for (const width of [390, 768]) {
    console.log('Checking viewport:', width)
    await page.setViewportSize({ width, height: 844 })
    for (const route of ['dashboard', 'camiones', 'conductores', 'clientes', 'viajes', 'fletes', 'remisiones', 'combustible', 'mantenimiento', 'reportes', 'usuarios', 'gps']) {
      await page.goto(origin + '/' + route)
      await page.waitForLoadState('networkidle')
      const size = await page.evaluate(() => ({ body: document.documentElement.scrollWidth, viewport: innerWidth }))
      assert.ok(size.body <= size.viewport + 1, route + ' overflows at ' + width + ': ' + JSON.stringify(size))
      if (width === 390) await page.screenshot({ path: resolve(run, route + '-movil.png'), fullPage: true })
    }
  }
  await page.route('**/api/clientes', route => route.abort())
  await page.goto(origin + '/clientes')
  await page.getByText('No se pudo conectar con el servidor.', { exact: false }).waitFor()
  await page.unroute('**/api/clientes')
  await page.getByRole('button', { name: 'Reintentar' }).click()
  await page.getByText('COBOCE R.L. (demostración)', { exact: true }).first().waitFor()
  await page.getByRole('button', { name: 'Abrir menú', exact: true }).click()
  await page.getByRole('button', { name: 'Cerrar Sesion' }).click()
  await page.waitForURL('**/login')
  await login('demo.chofer')
  await page.getByText('Cemento de prueba final', { exact: true }).first().waitFor()
  await page.goto(origin + '/usuarios')
  await page.waitForURL('**/chofer/dashboard')
  const permissions = await page.evaluate(async () => {
    const session = JSON.parse(localStorage.getItem('tm_auth_session'))
    return (await fetch('/api/clientes', { headers: { Authorization: 'Bearer ' + session.token } })).status
  })
  assert.equal(permissions, 403)
  await page.evaluate(() => { const s = JSON.parse(localStorage.getItem('tm_auth_session')); s.token = 'expired'; localStorage.setItem('tm_auth_session', JSON.stringify(s)) })
  await page.reload()
  await page.waitForURL('**/login')
  assert.deepEqual(failures, [], 'Browser errors')
  console.log('Browser checks passed: required fields, create/save/reload, delivery, return, all modules, report, mobile widths, driver permissions and invalid session.')
  console.log('Screenshots and isolated database: ' + run)
} catch (error) {
  writeFileSync(resolve(run, 'backend.log'), backendLog)
  if (page && !page.isClosed()) {
    console.error('Page at failure:', page.url(), (await page.locator('body').innerText()).slice(0, 1400))
    await page.screenshot({ path: resolve(run, 'failure.png'), fullPage: true }).catch(() => {})
  }
  throw error
} finally {
  await browser?.close()
  await new Promise(r => server.close(r))
  backend.kill()
}
