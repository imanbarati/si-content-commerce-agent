#!/usr/bin/env node
// Enforce the mandatory coordination contract.
import { existsSync, readFileSync } from 'node:fs'
import { resolve } from 'node:path'

const root = resolve(import.meta.dirname, '..')
const required = [
  '# AGENTS.md',
  '## Rule 1: one branch',
  '## Rule 2: claim before you edit',
  '## Rule 3: default lanes',
  '## Rule 4: no cross-lane edits',
  '## Rule 5: verification',
  'OpenCode',
  'Gemini4 Neon',
  'Hermes',
]
const failures = []

for (const file of ['AGENTS.md', 'SIGNALS.md']) {
  if (!existsSync(resolve(root, file))) failures.push(`Missing mandatory file: ${file}`)
}

if (existsSync(resolve(root, 'AGENTS.md'))) {
  const content = readFileSync(resolve(root, 'AGENTS.md'), 'utf8')
  for (const marker of required) {
    if (!content.includes(marker)) failures.push(`AGENTS.md missing required marker: ${marker}`)
  }
}

if (failures.length) {
  failures.forEach((item) => console.error(item))
  process.exit(1)
}

console.log('Agent contract OK: AGENTS.md and SIGNALS.md present, all rules found.')
