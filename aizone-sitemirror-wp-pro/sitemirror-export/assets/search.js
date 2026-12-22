(() => {
  const form = document.getElementById('smwp-local-search');
  if (!form) return;
  const input = document.getElementById('q'), results = document.getElementById('smwp-search-results'), status = document.getElementById('smwp-search-status');
  const normalize = value => value.normalize('NFKC').toLocaleLowerCase();
  function search(query) {
    query = query.trim().slice(0, 200); input.value = query; results.replaceChildren();
    if (!query) { status.textContent = 'Enter a phrase to search exported pages.'; return; }
    const terms = normalize(query).split(/\s+/).slice(0, 12);
    const matches = (window.SMWP_SEARCH_INDEX || []).map(page => {
      const title = normalize(page.title), text = normalize(page.text), content = title + ' ' + text;
      return { ...page, score: terms.every(term => content.includes(term)) ? terms.reduce((score, term) => score + (title.includes(term) ? 5 : 1), 0) : 0 };
    }).filter(page => page.score).sort((a, b) => b.score - a.score || a.title.localeCompare(b.title));
    status.textContent = matches.length + (matches.length === 1 ? ' page found.' : ' pages found.') + (matches.length > 50 ? ' Showing the first 50.' : '');
    for (const page of matches.slice(0, 50)) {
      const li = document.createElement('li'), heading = document.createElement('h2'), link = document.createElement('a'), snippet = document.createElement('p');
      const url = new URL(page.url, window.location.href);
      if (url.origin !== window.location.origin || !['http:', 'https:', 'file:'].includes(url.protocol)) continue;
      if (url.protocol === 'file:' && url.pathname.endsWith('/')) url.pathname += 'index.html';
      link.href = url.href; link.textContent = page.title; heading.append(link);
      const at = normalize(page.text).indexOf(terms[0]), start = Math.max(0, at - 70);
      snippet.textContent = (start ? '…' : '') + page.text.slice(start, start + 260) + (page.text.length > start + 260 ? '…' : '');
      li.append(heading, snippet); results.append(li);
    }
  }
  form.addEventListener('submit', event => { event.preventDefault(); const query = input.value.trim().slice(0, 200); const url = new URL(window.location.href); url.searchParams.set('q', query); history.replaceState(null, '', url); search(query); });
  search(new URLSearchParams(location.search).get('q') || '');
})();
