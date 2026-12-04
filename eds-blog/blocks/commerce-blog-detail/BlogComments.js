import { fetchComments, addComment, formatDate } from '../commerce-blog/blog-shared.js';

// Magefan-style author_type: 2 = admin reply.
const AUTHOR_TYPE_ADMIN = 2;

// Everything a reader typed goes in via textContent / .value, never innerHTML.
function el(tag, className, text) {
  const node = document.createElement(tag);
  if (className) node.className = className;
  if (text != null) node.textContent = text;
  return node;
}

function renderComment(comment, childrenOf, onReply) {
  const item = el('li', 'commerce-blog-comments__item');
  item.id = `comment-${comment.id}`;

  const header = el('div', 'commerce-blog-comments__header');
  header.append(el('span', 'commerce-blog-comments__author', comment.author_nickname || 'Guest'));
  if (comment.author_type === AUTHOR_TYPE_ADMIN) {
    header.append(el('span', 'commerce-blog-comments__badge', 'Admin'));
  }
  if (comment.created_at) {
    const time = el('time', 'commerce-blog-comments__date', formatDate(comment.created_at));
    time.dateTime = comment.created_at;
    header.append(time);
  }

  const text = el('p', 'commerce-blog-comments__text', comment.text);

  const reply = el('button', 'commerce-blog-comments__reply', 'Reply');
  reply.type = 'button';
  reply.addEventListener('click', () => onReply(comment));

  item.append(header, text, reply);

  const children = childrenOf.get(String(comment.id)) || [];
  if (children.length) {
    const list = el('ol', 'commerce-blog-comments__list commerce-blog-comments__list--replies');
    children.forEach((child) => list.append(renderComment(child, childrenOf, onReply)));
    item.append(list);
  }
  return item;
}

function renderThread(listWrap, comments, onReply) {
  listWrap.innerHTML = '';
  if (!comments.length) {
    listWrap.append(el('p', 'commerce-blog-comments__empty', 'No comments yet. Be the first to comment!'));
    return;
  }

  // Group replies under their parent. A reply whose parent isn't in the
  // approved set (e.g. the parent is still pending) is shown at the top level.
  const ids = new Set(comments.map((c) => String(c.id)));
  const childrenOf = new Map();
  const roots = [];
  comments.forEach((c) => {
    const parent = c.parent_id ? String(c.parent_id) : '';
    if (parent && ids.has(parent)) {
      if (!childrenOf.has(parent)) childrenOf.set(parent, []);
      childrenOf.get(parent).push(c);
    } else {
      roots.push(c);
    }
  });

  const list = el('ol', 'commerce-blog-comments__list');
  roots.forEach((c) => list.append(renderComment(c, childrenOf, onReply)));
  listWrap.append(list);
}

function field(labelText, control) {
  const label = el('label', 'commerce-blog-comments__field');
  label.append(el('span', 'commerce-blog-comments__label', labelText), control);
  return label;
}

function renderForm(post) {
  const form = el('form', 'commerce-blog-comments__form');
  form.append(el('h3', 'commerce-blog-comments__form-title', 'Leave a comment'));

  // Shown while replying to a specific comment.
  const replyBar = el('div', 'commerce-blog-comments__replying');
  replyBar.hidden = true;
  const replyText = el('span');
  const cancelReply = el('button', 'commerce-blog-comments__cancel', 'Cancel');
  cancelReply.type = 'button';
  replyBar.append(replyText, cancelReply);

  const name = el('input');
  name.name = 'author_nickname';
  name.required = true;
  name.maxLength = 100;
  name.autocomplete = 'name';

  const email = el('input');
  email.name = 'author_email';
  email.type = 'email';
  email.required = true;
  email.maxLength = 255;
  email.autocomplete = 'email';

  const text = el('textarea');
  text.name = 'text';
  text.required = true;
  text.rows = 5;
  text.maxLength = 5000;

  const status = el('p', 'commerce-blog-comments__status');
  status.setAttribute('role', 'status');
  status.hidden = true;

  const submit = el('button', 'commerce-blog-comments__submit', 'Submit comment');
  submit.type = 'submit';

  const row = el('div', 'commerce-blog-comments__row');
  row.append(field('Name *', name), field('Email * (not published)', email));
  form.append(replyBar, row, field('Comment *', text), status, submit);

  let parentId = '';
  const setReplyTo = (comment) => {
    parentId = comment ? String(comment.id) : '';
    replyBar.hidden = !comment;
    replyText.textContent = comment ? `Replying to ${comment.author_nickname || 'Guest'}` : '';
    if (comment) {
      form.scrollIntoView({ behavior: 'smooth', block: 'start' });
      text.focus({ preventScroll: true });
    }
  };
  cancelReply.addEventListener('click', () => setReplyTo(null));

  const showStatus = (message, isError) => {
    status.hidden = false;
    status.textContent = message;
    status.classList.toggle('commerce-blog-comments__status--error', !!isError);
  };

  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    if (!form.reportValidity()) return;

    const nickname = name.value.trim();
    const body = text.value.trim();
    if (!nickname || !body) {
      showStatus('Please enter your name and a comment.', true);
      return;
    }

    submit.disabled = true;
    submit.textContent = 'Submitting…';
    status.hidden = true;
    try {
      const input = {
        post_id: String(post.id),
        author_nickname: nickname,
        author_email: email.value.trim(),
        text: body,
      };
      if (parentId) input.parent_id = parentId;
      if (Array.isArray(post.store_ids) && post.store_ids.length === 1) {
        [input.store_id] = post.store_ids;
      }
      await addComment(input);
      text.value = '';
      setReplyTo(null);
      showStatus('Thank you! Your comment has been submitted and will appear once it is approved.');
    } catch (err) {
      // eslint-disable-next-line no-console
      console.error('commerce-blog-detail: failed to submit comment', err);
      showStatus('Sorry, we couldn’t submit your comment. Please try again.', true);
    } finally {
      submit.disabled = false;
      submit.textContent = 'Submit comment';
    }
  });

  return { form, setReplyTo };
}

/**
 * Comments section under the post: approved comments (threaded) plus a form
 * that posts new comments for moderation.
 * @param {Element} container
 * @param {object} post The post from fetchBlogWithCategories
 */
export default function decorateComments(container, post) {
  if (!post?.id) return;
  container.innerHTML = '';

  const heading = el('h2', 'commerce-blog-comments__title', 'Comments');
  const listWrap = el('div', 'commerce-blog-comments__thread');
  listWrap.setAttribute('aria-busy', 'true');
  listWrap.append(el('p', 'commerce-blog-comments__empty', 'Loading comments…'));

  const { form, setReplyTo } = renderForm(post);
  container.append(heading, listWrap, form);

  fetchComments(post.id)
    .then((comments) => {
      listWrap.removeAttribute('aria-busy');
      if (comments.length) heading.textContent = `Comments (${comments.length})`;
      renderThread(listWrap, comments, setReplyTo);
    })
    .catch((err) => {
      // eslint-disable-next-line no-console
      console.error('commerce-blog-detail: failed to load comments', err);
      listWrap.removeAttribute('aria-busy');
      listWrap.innerHTML = '';
      listWrap.append(el('p', 'commerce-blog-comments__empty', 'Comments couldn’t be loaded right now.'));
    });
}
