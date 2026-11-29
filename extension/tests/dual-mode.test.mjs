import test from 'node:test'
import assert from 'node:assert/strict'
import { DEFAULT_SETTINGS, isConnected, wpRestUrl, wpAuthHeader } from '../core.js'

test('default mode is standalone', () => {
  assert.equal(DEFAULT_SETTINGS.mode, 'standalone')
  assert.equal(isConnected(DEFAULT_SETTINGS), false)
})

test('connected mode requires site, user and application password', () => {
  const partial = { ...DEFAULT_SETTINGS, mode: 'wordpress', wpSiteUrl: 'https://posmana.com' }
  assert.equal(isConnected(partial), false)
  const full = { ...partial, wpUser: 'admin', wpAppPassword: 'abcd efgh' }
  assert.equal(isConnected(full), true)
  assert.equal(full.mode, 'wordpress')
})

test('WordPress REST URL uses plain permalinks and the plugin namespace', () => {
  assert.equal(
    wpRestUrl('https://posmana.com/', '/status'),
    'https://posmana.com/wp/index.php?rest_route=/posmana-agent/v1/status'
  )
  assert.throws(() => wpRestUrl('', 'status'), /site URL is not configured/)
})

test('auth header is Basic over user and application password', () => {
  const header = wpAuthHeader({ wpUser: 'admin', wpAppPassword: 'secret' })
  assert.equal(header, `Basic ${btoa('admin:secret')}`)
  assert.throws(() => wpAuthHeader({ wpUser: 'admin' }), /application password/)
})
