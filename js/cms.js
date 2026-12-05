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

  fetch('content-api.php?type=all', { headers: { Accept: 'application/json' } })
    .then(function (response) {
      if (!response.ok) throw new Error('Settings unavailable');
      return response.json();
    })
    .then(function (data) {
      const settings = data && data.site_settings;
      if (!settings || typeof settings !== 'object') return;
      const socialMap = [
        { key: 'social_facebook', label: 'Facebook', icon: 'fa-brands fa-facebook-f' },
        { key: 'social_linkedin', label: 'LinkedIn', icon: 'fa-brands fa-linkedin-in' },
        { key: 'social_youtube', label: 'YouTube', icon: 'fa-brands fa-youtube' },
        { key: 'social_instagram', label: 'Instagram', icon: 'fa-brands fa-instagram' }
      ];
      const firstSocial = document.querySelector('footer a.social-icon');
      const socialContainer = firstSocial ? firstSocial.parentElement : null;

      socialMap.forEach(function (item) {
        const hasKey = Object.prototype.hasOwnProperty.call(settings, item.key);
        const url = typeof settings[item.key] === 'string' ? settings[item.key].trim() : '';
        let anchor = document.querySelector('footer a[aria-label="' + item.label + '"]');
        if (!url) {
          if (hasKey && anchor) {
            anchor.remove();
          }
          return;
        }
        if (!/^https?:\/\//i.test(url)) return;
        if (!anchor && socialContainer) {
          anchor = document.createElement('a');
          anchor.setAttribute('target', '_blank');
          anchor.setAttribute('rel', 'noopener noreferrer');
          anchor.className = 'social-icon';
          anchor.setAttribute('aria-label', item.label);
          const iconEl = document.createElement('i');
          iconEl.className = item.icon;
          anchor.appendChild(iconEl);
          socialContainer.appendChild(anchor);
        }
        if (anchor) {
          anchor.href = url;
        }
      });
    })
    .catch(function () {});
})();
