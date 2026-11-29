const out = document.getElementById('output')
const status = document.getElementById('status')

function show(value) {
  out.textContent = typeof value === 'string' ? value : JSON.stringify(value, null, 2)
}

async function send(message) {
  status.textContent = 'Working…'
  try {
    const response = await chrome.runtime.sendMessage(message)
    if (!response?.ok) throw new Error(response?.error || 'Unknown error')
    show(response.result)
    await refresh()
    return response.result
  } catch (error) {
    status.textContent = 'Error: ' + error.message
    show(error.message)
    return null
  }
}

async function refresh() {
  const response = await chrome.runtime.sendMessage({ type: 'status' })
  if (response?.ok) {
    const r = response.result
    const mode = r.mode === 'wordpress' ? 'WordPress' : 'Standalone'
    const remote = r.remote ? ` · WP ${r.remote.site || ''}` : ''
    status.textContent = `${mode}${remote} · ${r.posts} posts · ${r.reports} reports · ${r.suggestions} suggestions · ${r.researchProvider}`
  }
}

document.getElementById('sync-feeds').addEventListener('click', () => send({ type: 'syncFeeds' }))
document.getElementById('sync-prices').addEventListener('click', () => send({ type: 'syncPrices' }))
document.getElementById('research').addEventListener('click', () => {
  const sku = document.getElementById('sku').value.trim()
  if (sku) send({ type: 'research', sku })
})
document.getElementById('clean').addEventListener('click', () => {
  const text = document.getElementById('text').value
  send({ type: 'cleanText', text })
})
document.getElementById('options').addEventListener('click', () => chrome.runtime.openOptionsPage())

refresh()

document.getElementById('audit-tab').addEventListener('click', async () => {
  status.textContent = 'Auditing this tab…'
  try {
    const [tab] = await chrome.tabs.query({ active: true, currentWindow: true })
    if (!tab) throw new Error('No active tab')
    const [{ result }] = await chrome.scripting.executeScript({
      target: { tabId: tab.id },
      func: () => ({
        url: location.href,
        title: document.title,
        description: document.querySelector('meta[name="description"]')?.content || '',
        canonical: document.querySelector('link[rel="canonical"]')?.href || '',
        h1: document.querySelector('h1')?.innerText || '',
        jsonLd: document.querySelectorAll('script[type="application/ld+json"]').length,
      }),
    })
    show(result)
    status.textContent = 'Tab audit complete'
  } catch (error) {
    status.textContent = 'Audit failed: ' + error.message
    show(error.message)
  }
})

document.getElementById('analyze-ads').addEventListener('click', () => {
  const csv = document.getElementById('text').value
  send({ type: 'analyzeAds', csv })
})
