(function () {
  const selectors = 'h1,h2,h3,h4,h5,p,span,a,button,li,label,blockquote,time,strong,em';

  function normalize(value) {
    return value.replace(/\s+/gu, ' ').trim();
  }

  function hash(value) {
    let result = 0x811c9dc5;
    new TextEncoder().encode(value).forEach(function (byte) {
      result ^= byte;
      result = Math.imul(result, 0x01000193);
    });
    return (result >>> 0).toString(16).padStart(8, '0');
  }

  function pageName() {
    const file = window.location.pathname.split('/').filter(Boolean).pop() || 'index.html';
    return file.replace(/\.html$/i, '') || 'index';
  }

  function contentScope(element) {
    return element.closest('header,footer,#mobile-menu') ? 'global' : page;
  }

  const page = pageName();
  fetch('content-api.php', { headers: { Accept: 'application/json' } })
    .then(function (response) {
      if (!response.ok) throw new Error('CMS unavailable');
      return response.json();
    })
    .then(function (values) {
      document.querySelectorAll(selectors).forEach(function (element) {
        if (element.children.length > 0) return;
        if (page === 'blog' && element.closest('article')) return;
        const original = normalize(element.textContent);
        if (!original) return;
        const key = 'page:' + contentScope(element) + ':text:' + hash(original);
        if (Object.prototype.hasOwnProperty.call(values, key)) {
          element.textContent = values[key];
        }
      });

      document.querySelectorAll('img[src]').forEach(function (image) {
        if (page === 'blog' && image.closest('article')) return;
        const source = image.getAttribute('src').trim();
        if (!source) return;
        const key = 'page:' + contentScope(image) + ':image:' + hash(source);
        if (Object.prototype.hasOwnProperty.call(values, key)) {
          image.src = values[key];
        }
      });

      if (page === 'blog') {
        document.querySelectorAll('article').forEach(function (card) {
          const link = card.querySelector('a[href^="/blog/"]');
          if (!link) return;
          const slug = link.getAttribute('href').split('/').pop();
          const value = function (field) { return values['article:' + slug + ':' + field]; };
          const title = card.querySelector('h3');
          const excerpt = card.querySelector('p');
          const image = card.querySelector('img');
          const metadata = card.querySelector('.text-xs.text-primary');
          const labels = metadata ? metadata.querySelectorAll('span') : [];
          if (title && value('title')) title.textContent = value('title');
          if (excerpt && value('excerpt')) excerpt.textContent = value('excerpt');
          if (image && value('image')) image.src = value('image');
          if (labels[0] && value('category')) labels[0].textContent = value('category');
          if (labels[1] && value('time')) labels[1].textContent = value('time');
        });
      }
    })
    .catch(function () {});
})();
