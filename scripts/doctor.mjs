#!/usr/bin/env node
// One-command environment check. No credentials required.
import { existsSync } from 'node:fs'
import { spawnSync } from 'node:child_process'
import { resolve } from 'node:path'

const root = resolve(import.meta.dirname, '..')
const problems = []

function run(command, args) {
  return spawnSync(command, args, { cwd: root, encoding: 'utf8' })
}

console.log('SI Agent doctor')
console.log('===============')

const nodeMajor = Number(process.versions.node.split('.')[0])
console.log(`Node: ${process.version} ${nodeMajor >= 20 ? 'OK' : 'needs >=20'}`)
if (nodeMajor < 20) problems.push('Upgrade Node to 20 or newer')

for (const dir of ['worker', 'extension']) {
  const ready = existsSync(resolve(root, dir, 'node_modules'))
  console.log(`${dir} dependencies: ${ready ? 'installed' : 'missing'}`)
  if (!ready) problems.push(`Run npm install --prefix ${dir}`)
}

const workerEntry = resolve(root, 'worker', 'src', 'node-server.mjs')
console.log(`Worker entry: ${existsSync(workerEntry) ? 'present' : 'missing'}`)
if (!existsSync(workerEntry)) problems.push('worker/src/node-server.mjs is missing')

for (const file of ['AGENTS.md', 'SIGNALS.md']) {
  const present = existsSync(resolve(root, file))
  console.log(`${file}: ${present ? 'present' : 'MISSING (mandatory)'}`)
  if (!present) problems.push(`${file} is mandatory`)
}

const php = run('php', ['-v'])
console.log(`PHP: ${php.status === 0 ? 'available' : 'not installed (WordPress tests only)'}`)

if (problems.length) {
  console.log('\nFix these first:')
  problems.forEach((item) => console.log(`  - ${item}`))
  process.exitCode = 1
} else {
  console.log('\nReady. Start with: npm run dev')
  console.log('Check everything with: npm run check')
}
