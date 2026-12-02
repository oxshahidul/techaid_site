(async function () {
  const segments = window.location.pathname.split('/').filter(Boolean);
  const articleKey = segments[0] === 'blog'
    ? segments[1]
    : new URLSearchParams(window.location.search).get('article');

  try {
    const responses = await Promise.all([
      fetch('content-api.php?type=articles').catch(function () { return null; }),
      fetch('blog-data.json'),
      fetch('content-api.php').catch(function () { return null; })
    ]);
    const dbArticles = responses[0] && responses[0].ok ? await responses[0].json() : {};
    const jsonArticles = responses[1].ok ? await responses[1].json() : {};
    const articles = Object.keys(dbArticles).length > 0 ? dbArticles : jsonArticles;
    const values = responses[2] && responses[2].ok ? await responses[2].json() : {};
    const resolvedKey = articles[articleKey] ? articleKey : 'infrastructure';
    const article = articles[resolvedKey];
    ['category', 'time', 'title', 'image', 'excerpt'].forEach(function (field) {
      const key = 'article:' + resolvedKey + ':' + field;
      if (Object.prototype.hasOwnProperty.call(values, key)) article[field] = values[key];
    });
    const paragraphsKey = 'article:' + resolvedKey + ':paragraphs';
    if (Object.prototype.hasOwnProperty.call(values, paragraphsKey)) {
      article.paragraphs = values[paragraphsKey].split(/\r?\n\s*\r?\n/).map(function (paragraph) {
        return paragraph.trim();
      }).filter(Boolean);
    }

    document.title = article.title + ' - TechAid Technology';
    document.getElementById('article-banner-title').textContent = article.category;
    const image = document.getElementById('article-image');
    image.src = article.image;
    image.alt = article.title;
    document.getElementById('article-category').textContent = article.category;
    document.getElementById('article-read-time').textContent = article.time;
    document.getElementById('article-title').textContent = article.title;
    const content = document.getElementById('article-content');
    content.replaceChildren(...article.paragraphs.map(function (paragraph) {
      const element = document.createElement('p');
      element.textContent = paragraph;
      return element;
    }));
    const relatedContainer = document.getElementById('related-articles');
    relatedContainer.replaceChildren();
    Object.keys(articles).filter(function (key) { return key !== articleKey; }).forEach(function (key) {
      const related = articles[key];
      const link = document.createElement('a');
      link.href = 'blog-post?article=' + encodeURIComponent(key);
      link.className = 'group flex gap-3 items-center border-b border-primary/10 pb-4 last:border-0 last:pb-0';
      const relatedImage = document.createElement('img');
      relatedImage.src = values['article:' + key + ':image'] || related.image;
      relatedImage.alt = '';
      relatedImage.className = 'w-20 h-16 rounded-lg object-cover shrink-0';
      const details = document.createElement('span');
      const category = document.createElement('span');
      category.className = 'block text-xs text-primary font-semibold mb-1';
      category.textContent = values['article:' + key + ':category'] || related.category;
      const title = document.createElement('span');
      title.className = 'block text-sm font-semibold text-primary-dark group-hover:text-primary transition-colors';
      title.textContent = values['article:' + key + ':title'] || related.title;
      details.append(category, title);
      link.append(relatedImage, details);
      relatedContainer.append(link);
    });
  } catch (error) {
    console.error('Could not load CMS article overrides.', error);
  }
})();
