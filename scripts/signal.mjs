#!/usr/bin/env node
// Append a coordination signal. Never rewrites existing lines.
import { appendFileSync, existsSync, writeFileSync } from 'node:fs'
import { resolve } from 'node:path'

const root = resolve(import.meta.dirname, '..')
const args = process.argv.slice(2)
const value = (flag) => {
  const index = args.indexOf(flag)
  return index >= 0 ? args[index + 1] : ''
}
const agent = value('--agent')
const state = value('--state')
const files = value('--files')
const allowed = ['start', 'done', 'request']

if (!agent || !allowed.includes(state) || !files) {
  console.error('Usage: npm run signal -- --agent NAME --state start|done|request --files "a,b"')
  process.exit(1)
}

const target = resolve(root, 'SIGNALS.md')
if (!existsSync(target)) {
  writeFileSync(target, '# Agent signals\n\nAppend-only log.\n\n| Time (UTC) | Agent | State | Files |\n|---|---|---|---|\n')
}
appendFileSync(target, `| ${new Date().toISOString()} | ${agent} | ${state.toUpperCase()} | ${files} |\n`)
console.log(`Signal appended: ${agent} ${state.toUpperCase()}`)
