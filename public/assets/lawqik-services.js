const workspace = document.querySelector('[data-workspace]');
const find = (selector) => workspace.querySelector(selector);
const { base, flow, service, lawyer, title, orders, profileTemplate } = workspace.dataset;
const csrf = document.querySelector('meta[name="csrf-token"]').content;
const requests = new Map();
const requestForm = find('[data-request]');
const notice = find('[data-status]');
const errorNotice = find('[data-error]');
const checkoutPanel = find('[data-checkout]');
const pay = find('[data-pay]');
const money = (minor, currency = 'INR') => new Intl.NumberFormat('en-IN', { style: 'currency', currency }).format(Number(minor) / 100);
const list = (data) => Array.isArray(data) ? data : (data?.data || []);
const label = (text) => String(text || '').replaceAll('_', ' ');
const secureUrl = (url) => {
    if (!url) throw new Error('The download is unavailable.');
    const parsed = new URL(url, location.origin);
    if (parsed.protocol !== 'https:' && parsed.origin !== location.origin) throw new Error('The download link is unavailable.');
    return parsed.href;
};

function show(element, message = '') {
    element.textContent = message;
    element.hidden = !message;
}

async function api(path, data, { method = 'POST', key } = {}) {
    const headers = { Accept: 'application/json' };
    let body;
    if (data !== undefined) {
        const upload = data instanceof FormData;
        body = upload ? data : JSON.stringify(data);
        if (!upload) headers['Content-Type'] = 'application/json';
        headers['X-CSRF-TOKEN'] = csrf;
        headers['Idempotency-Key'] = key || crypto.randomUUID();
    }
    const response = await fetch(base + path, { method: data === undefined ? 'GET' : method, headers, body, cache: 'no-store' });
    const result = await response.json().catch(() => ({}));
    if (!response.ok || result.success === false) {
        const details = result.error?.details || result.errors || {};
        const description = Object.values(details).flat().find((value) => typeof value === 'string');
        const error = new Error(response.status === 401 || response.status === 419
            ? 'Your session expired. Refresh the page and sign in again.'
            : description || result.error?.message || result.message || 'The service is unavailable. Please try again.');
        error.status = response.status;
        throw error;
    }
    return result.data;
}

async function postOnce(path, data, fingerprint = JSON.stringify(data)) {
    const lookup = path + '|' + fingerprint;
    const key = requests.get(lookup) || crypto.randomUUID();
    requests.set(lookup, key);
    try {
        const result = await api(path, data, { key });
        requests.delete(lookup);
        return result;
    } catch (error) {
        if (error.status && error.status < 500) requests.delete(lookup);
        throw error;
    }
}

function busy(container, work) {
    if (container.getAttribute('aria-busy') === 'true') return;
    const controls = [...container.querySelectorAll('button:not(:disabled)')];
    if (container.matches('button')) controls.push(container);
    container.setAttribute('aria-busy', 'true');
    controls.forEach((control) => { control.disabled = true; });
    show(errorNotice);
    Promise.resolve().then(work).catch((error) => show(errorNotice, error.message)).finally(() => {
        controls.forEach((control) => { control.disabled = false; });
        container.removeAttribute('aria-busy');
    });
}

function bind(form, handler) {
    form?.addEventListener('submit', (event) => {
        event.preventDefault();
        busy(form, () => handler(new FormData(form)));
    });
}

function options(select, entries, placeholder) {
    select.replaceChildren(new Option(placeholder, ''), ...entries.map(([value, text]) => new Option(text, value)));
}

const loadedScripts = new Map();
function loadScript(url) {
    if (!loadedScripts.has(url)) {
        loadedScripts.set(url, new Promise((resolve, reject) => {
            const script = document.createElement('script');
            script.src = url;
            script.onload = resolve;
            script.onerror = () => { loadedScripts.delete(url); script.remove(); reject(new Error('The payment provider could not load.')); };
            document.head.append(script);
        }));
    }
    return loadedScripts.get(url);
}

let currentCheckout;
let stripe;
let card;
let verification;
async function openCheckout(result) {
    const { checkout, payment } = result;
    if (!checkout || !payment?.public_id) throw new Error('The order was saved. Check My orders before requesting another payment.');
    currentCheckout = result;
    verification = null;
    card?.destroy();
    card = null;
    const cardHost = find('[data-stripe-card]');
    cardHost.hidden = true;
    find('[data-checkout-total]').textContent = money(payment.total_minor ?? checkout.amount_minor, payment.currency ?? checkout.currency);
    checkoutPanel.hidden = false;
    pay.hidden = checkout.type === 'manual' || payment.status === 'captured';
    pay.textContent = 'Pay securely';
    checkoutPanel.scrollIntoView({ block: 'nearest' });

    if (payment.status === 'captured') {
        show(notice, 'Payment confirmed. Your order is available in My orders.');
    } else if (checkout.type === 'manual') {
        show(notice, 'Your order is awaiting staff payment confirmation. Check My orders for updates.');
    } else if (checkout.type === 'stripe_payment_intent') {
        if (!workspace.dataset.stripeKey) {
            pay.hidden = true;
            throw new Error('Card checkout is temporarily unavailable. Your order is saved.');
        }
        await loadScript('https://js.stripe.com/v3/');
        stripe ??= window.Stripe(workspace.dataset.stripeKey);
        card = stripe.elements().create('card');
        cardHost.hidden = false;
        card.mount(cardHost);
    }
}

function razorpayCredentials(checkout) {
    return new Promise((resolve, reject) => {
        const options = checkout.checkout_options || {};
        const instance = new window.Razorpay({
            ...options,
            name: 'LawQik',
            key: checkout.key_id,
            amount: checkout.amount_minor,
            currency: checkout.currency,
            order_id: checkout.order_id,
            handler: resolve,
            modal: { ondismiss: () => reject(new Error('Checkout closed. Your order is still available in My orders.')) },
        });
        instance.on('payment.failed', (event) => reject(new Error(event.error?.description || 'The payment provider declined the payment.')));
        instance.open();
    });
}

pay.addEventListener('click', () => busy(pay, async () => {
    const { checkout, payment } = currentCheckout;
    if (!verification) {
        if (checkout.type === 'razorpay_order') {
            await loadScript('https://checkout.razorpay.com/v1/checkout.js');
            verification = await razorpayCredentials(checkout);
        } else if (checkout.type === 'stripe_payment_intent' && card) {
            const result = await stripe.confirmCardPayment(checkout.client_secret, { payment_method: { card } });
            if (result.error) throw new Error(result.error.message);
            verification = { provider_payment_id: result.paymentIntent.id, provider_order_id: result.paymentIntent.id, method: 'card' };
        } else {
            throw new Error('Online payment is temporarily unavailable.');
        }
    }
    pay.textContent = 'Check payment status';
    const confirmed = await postOnce('/payments/' + payment.public_id + '/verify', verification);
    if (confirmed.status === 'captured') {
        pay.hidden = true;
        show(notice, 'Payment confirmed. Open My orders to see the latest status.');
    } else {
        show(notice, 'Your payment is being checked. You can confirm the status in My orders.');
    }
}));

async function resumePayment(payment) {
    if (payment.metadata?.checkout) {
        await openCheckout({ payment, checkout: payment.metadata.checkout });
    } else {
        throw new Error('This order is awaiting payment confirmation.');
    }
}

let pendingConsultation;
let documentUpload;
let aiConversation;
let feeVersion = 0;

async function updateFee() {
    const fee = find('[data-fee]');
    const version = ++feeVersion;
    try {
        let price;
        if (flow === 'advice' && requestForm.elements.subcategory_id.value) {
            price = await api('/written-advice/fees?subcategory_id=' + requestForm.elements.subcategory_id.value);
        } else if (['chat', 'session'].includes(flow) && requestForm.elements.subcategory_id.value) {
            price = await api('/chat/quote', {
                consultation_type_code: 'chat',
                subcategory_id: Number(requestForm.elements.subcategory_id.value),
                duration_minutes: Number(requestForm.elements.duration_minutes.value),
                instant: flow === 'chat' && !lawyer,
                ...(flow === 'session' ? { lawyer_profile_id: Number(lawyer) } : {}),
            });
        } else if (flow === 'drafting') {
            const data = await api('/drafting/types');
            const draftTypes = data.types || [];
            options(requestForm.elements.draft_type, draftTypes.map((type) => [type, label(type)]), 'Choose a document type');
            price = data.fee;
        } else if (flow === 'analysis') {
            const data = await api('/document-analysis/fees');
            price = data.ai_only;
        }
        if (version === feeVersion) fee.textContent = price?.total_minor !== undefined ? 'Current price · ' + money(price.total_minor, price.currency) : '';
    } catch (error) {
        if (version === feeVersion) fee.textContent = error.message;
    }
}

async function loadSlots() {
    const field = requestForm.elements.scheduled_at;
    const date = requestForm.elements.date.value;
    const duration = requestForm.elements.duration_minutes.value;
    if (!date) {
        options(field, [], 'Choose a date first');
        return;
    }
    options(field, [], 'Checking availability…');
    try {
        const data = await api('/lawyers/' + lawyer + '/availability?' + new URLSearchParams({ date, duration_minutes: duration }));
        if (date !== requestForm.elements.date.value || duration !== requestForm.elements.duration_minutes.value) return;
        const times = new Intl.DateTimeFormat('en-IN', { timeZone: 'Asia/Kolkata', hour: 'numeric', minute: '2-digit' });
        options(field, data.slots.map(({ start }) => [start, times.format(new Date(start))]), data.slots.length ? 'Choose a time (IST)' : 'No slots on this date');
    } catch (error) {
        if (date === requestForm.elements.date.value) options(field, [], error.message);
    }
}

function appendMessage(container, author, text, attachment, sentAt, fileName) {
    const item = document.createElement('article');
    const name = document.createElement('strong');
    const content = document.createElement('p');
    name.textContent = author;
    content.textContent = text;
    item.append(name);
    if (sentAt) {
        const time = document.createElement('time');
        time.dateTime = sentAt;
        time.textContent = ' · ' + new Date(sentAt).toLocaleString();
        item.append(time);
    }
    item.append(content);
    if (attachment) {
        const download = document.createElement('button');
        download.type = 'button';
        download.className = 'button button-light';
        download.textContent = fileName || 'Download attachment';
        download.addEventListener('click', () => busy(download, async () => {
            const documentData = activeThread.kind === 'chat'
                ? await api(activeThread.path + '/attachments/' + attachment)
                : (await api(activeThread.path + '/attachments')).find((item) => item.id === attachment);
            location.href = secureUrl(documentData?.url);
        }));
        item.append(download);
    }
    container.append(item);
}

async function allThreadMessages(path) {
    const messages = [];
    for (let page = 1; ; page++) {
        const response = await api(path + '/messages?page=' + page);
        messages.push(...list(response));
        if (page >= (response?.meta?.last_page ?? 1)) return messages;
    }
}

async function loadBalance() {
    const data = await api('/ai/credits/balance');
    show(find('[data-balance]'), data.free_questions_remaining + ' free questions remaining · ' + data.balance + ' credits');
}

async function submitService(fields) {
    const data = Object.fromEntries(fields);
    const coupon = data.coupon_code || undefined;
    let result;
    switch (flow) {
        case 'chat':
        case 'session':
        case 'review':
        case 'custom': {
            const selectedDocument = requestForm.elements.document_type?.selectedOptions[0];
            const payload = {
                consultation_type_code: 'chat',
                subcategory_id: Number(selectedDocument?.dataset.subcategory ?? data.subcategory_id),
                ...(data.duration_minutes ? { duration_minutes: Number(data.duration_minutes) } : {}),
                ...(data.notes !== undefined ? { notes: ['chat', 'session'].includes(service) ? data.notes : 'Legal Document Support · ' + title + '\n' + data.notes } : {}),
                ...(flow === 'session' ? { lawyer_profile_id: Number(lawyer), scheduled_at: data.scheduled_at } : {}),
                ...(flow === 'chat' && lawyer ? { preferred_lawyer_profile_id: Number(lawyer) } : {}),
                ...(flow === 'review' ? { document_pages: Number(data.document_pages), document_type: data.document_type, notes: 'Document review for ' + data.document_type } : {}),
                ...(flow === 'custom' ? { custom_service: service, service_form_revision: data.service_form_revision, service_answers: fields.getAll('service_answers') } : {}),
            };
            const fileKey = data.file instanceof File && data.file.size > 0
                ? [data.file.name, data.file.size, data.file.lastModified].join('|') : '';
            if (flow === 'review' && !fileKey) throw new Error('Choose a document to review.');
            const fingerprint = JSON.stringify([payload, fileKey]);
            if (pendingConsultation?.fingerprint !== fingerprint) {
                const consultation = await postOnce(flow === 'session' ? '/chat/appointment' : '/chat', payload);
                pendingConsultation = { fingerprint, consultation };
            }
            if (fileKey && !pendingConsultation.uploaded) {
                const upload = new FormData();
                upload.append('purpose', 'document_support');
                upload.append('file', data.file);
                await postOnce('/chat/' + pendingConsultation.consultation.public_id + '/attachments', upload, fileKey);
                pendingConsultation.uploaded = true;
            }
            result = await postOnce('/chat/payment', { consultation_id: pendingConsultation.consultation.id, coupon_code: coupon });
            break;
        }
        case 'advice':
            result = await postOnce('/written-advice/orders', { ...data, subcategory_id: Number(data.subcategory_id) });
            break;
        case 'analysis': {
            const file = data.file;
            const fingerprint = [file.name, file.size, file.lastModified].join('|');
            if (documentUpload?.fingerprint !== fingerprint) {
                const upload = new FormData();
                upload.append('file', file);
                const documentData = await postOnce('/document-analysis/documents', upload, fingerprint);
                documentUpload = { fingerprint, documentData };
            }
            result = await postOnce('/document-analysis/orders', {
                attachment_public_id: documentUpload.documentData.public_id,
                language: data.language,
                lawyer_review_requested: false,
                coupon_code: coupon,
            });
            break;
        }
        case 'drafting':
            result = await postOnce('/drafting/orders', { draft_type: data.draft_type, language: data.language, inputs: { details: data.details }, coupon_code: coupon });
            break;
        case 'credits':
            result = await postOnce('/ai/credits/purchases', { package_code: data.package_code, coupon_code: coupon });
            break;
        case 'ai': {
            const endpoint = aiConversation ? '/ai/conversations/' + aiConversation + '/messages' : '/ai/conversations';
            const answer = await postOnce(endpoint, { question: data.question, language: data.language });
            aiConversation = answer.conversation.public_id;
            const thread = find('[data-ai-thread]');
            appendMessage(thread, 'You', data.question);
            appendMessage(thread, 'AI Legal Assistant', [answer.message.body, answer.disclaimer].filter(Boolean).join('\n\n'));
            requestForm.elements.question.value = '';
            await loadBalance();
            return;
        }
        default:
            return;
    }
    find('[data-request-panel]').hidden = true;
    show(notice, 'Your request is saved. Review the payment amount below.');
    await openCheckout(result);
}

if (requestForm) {
    bind(requestForm, submitService);
    if (flow === 'session') {
        requestForm.elements.date.min = new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Kolkata', year: 'numeric', month: '2-digit', day: '2-digit' }).format(new Date());
        requestForm.elements.date.addEventListener('change', loadSlots);
        requestForm.elements.duration_minutes.addEventListener('change', loadSlots);
    }
    if (['chat', 'session', 'advice'].includes(flow)) requestForm.elements.subcategory_id.addEventListener('change', updateFee);
    if (['chat', 'session'].includes(flow)) requestForm.elements.duration_minutes.addEventListener('change', updateFee);
    if (['analysis', 'review', 'drafting'].includes(flow)) updateFee();
    if (['credits', 'ai'].includes(flow)) loadBalance().catch((error) => show(errorNotice, error.message));
    if (flow === 'credits') {
        api('/ai/credits/packages').then((items) => {
            options(requestForm.elements.package_code, items.map((item) => [item.code, item.name + ' · ' + money(item.price_minor, item.currency)]), 'Choose a credit package');
        }).catch((error) => show(errorNotice, error.message));
    }
}

let activeThread;
let refreshTimer;
const threadPanel = find('[data-thread-panel]');
const messageForm = find('[data-message]');
const attachmentForm = find('[data-attachment]');
const thread = find('[data-thread]');
const threadStatus = find('[data-thread-status]');
const endChat = find('[data-end-chat]');
const allowedChatState = (state) => ['accepted', 'active', 'in_progress'].includes(state);
const allowedAdviceState = (state) => ['assigned', 'in_progress', 'delivered'].includes(state);

async function refreshThread() {
    const current = activeThread;
    if (!current) return;
    const [data, chat] = await Promise.all([
        allThreadMessages(current.path),
        current.kind === 'chat' ? api(current.path) : Promise.resolve(null),
    ]);
    if (current !== activeThread) return;
    const state = chat?.status || current.state;
    const overview = find('[data-order-overview]');
    overview.hidden = !chat?.is_service_order;
    if (chat?.is_service_order) {
        const orderRevision = [chat.delivered_at, chat.requested_documents, chat.written_summary, chat.business_callback_pending, state, data.length].join('|');
        if (current.orderRevision !== orderRevision) {
            const files = await api(current.path + '/order-files');
            if (current !== activeThread) return;
            current.orderRevision = orderRevision;
            overview.replaceChildren();
            const title = document.createElement('h3');
            title.textContent = chat.service_title || 'Document review';
            overview.append(title);
            for (const value of [
                'Order total · ' + money(chat.total_minor),
                chat.business_callback_pending && 'Awaiting LawQik callback' +
                    (chat.business_callback_due_at ? ' by ' + new Date(chat.business_callback_due_at).toLocaleString('en-IN', { timeZone: 'Asia/Kolkata' }) + ' IST' : ''),
                chat.requested_documents && 'Documents requested · ' + chat.requested_documents,
                ...list(chat.order_answers).map(answer => answer.label + ' · ' + answer.value),
                chat.written_summary,
                chat.review_due_at && allowedChatState(state) && 'Review due · ' + new Date(chat.review_due_at).toLocaleString(),
            ].filter(Boolean)) {
                const paragraph = document.createElement('p');
                paragraph.textContent = value;
                overview.append(paragraph);
            }
            for (const file of list(files)) {
                overview.append(button(file.original_file_name, async () => {
                    const download = await api(current.path + '/attachments/' + file.id);
                    location.href = secureUrl(download.url);
                }));
            }
        }
    }
    const items = list(data);
    const revision = items.map((item) => [item.public_id || item.id, item.edited_at, item.deleted_at]).join('|');
    if (current.revision !== revision) {
        current.revision = revision;
        thread.replaceChildren();
        [...items].sort((a, b) => new Date(a.sent_at || a.created_at || 0) - new Date(b.sent_at || b.created_at || 0))
            .forEach((item) => {
                const sender = item.sender_type || item.sender_role;
                const author = sender === 'customer' || String(item.sender_user_id || item.sender_id) === workspace.dataset.customer
                    ? 'You' : sender === 'system' ? 'LawQik' : 'Advocate';
                appendMessage(thread, author, item.body || '', item.attachment_id, item.sent_at || item.created_at, item.attachment?.original_file_name);
            });
        if (!items.length) {
            const empty = document.createElement('p');
            empty.textContent = 'No messages yet.';
            thread.append(empty);
        }
        thread.scrollTop = thread.scrollHeight;
    }
    const canChat = allowedChatState(state)
        && (!chat?.is_service_order || !chat.review_due_at || new Date(chat.review_due_at) > new Date());
    const orderStatus = chat?.delivered_at ? 'Delivered · Closed'
        : canChat && chat?.requested_documents ? 'Waiting for documents'
        : chat?.is_service_order && !canChat && allowedChatState(state) ? 'Closed' : label(state);
    show(threadStatus, 'Status · ' + orderStatus);
    if (current.actionState !== state) {
        current.actionState = state;
        const actions = find('[data-consultation-actions]');
        actions.replaceChildren();
        if (chat?.status === 'waiting_customer_decision') {
            for (const [decision, name] of [['wait', 'Wait for this lawyer'], ['auto_assign', 'Find another lawyer']]) {
                actions.append(button(name, async () => {
                    await postOnce(current.path + '/wait-decision', { decision });
                    await refreshThread();
                }));
            }
        }
        if (chat && ['pending_payment', 'awaiting_assignment', 'offer_sent', 'waiting_customer_decision'].includes(state)) {
            actions.append(button('Cancel request', async () => {
                if (!window.confirm('Cancel this consultation request?')) return;
                await postOnce(current.path + '/cancel', { reason_code: 'customer_request' });
                await refreshThread();
            }));
        }
        actions.hidden = !actions.childElementCount;
    }
    messageForm.hidden = current.kind === 'chat' ? !canChat : !allowedAdviceState(state);
    attachmentForm.hidden = current.kind !== 'chat' || !canChat;
    endChat.hidden = current.kind !== 'chat' || state !== 'active';
}

async function openThread(kind, item) {
    clearInterval(refreshTimer);
    activeThread = {
        kind,
        path: (kind === 'chat' ? '/chat/' : '/written-advice/orders/') + item.public_id,
        state: item.status,
    };
    find('[data-thread-title]').textContent = kind === 'chat' ? 'Consultation chat' : item.subject;
    messageForm.reset();
    attachmentForm.reset();
    messageForm.hidden = true;
    attachmentForm.hidden = true;
    endChat.hidden = true;
    find('[data-consultation-actions]').hidden = true;
    thread.replaceChildren();
    threadPanel.hidden = false;
    threadPanel.scrollIntoView({ block: 'start' });
    const current = activeThread;
    await refreshThread();
    if (current !== activeThread) return;
    refreshTimer = setInterval(() => {
        if (!document.hidden) refreshThread().catch((error) => show(threadStatus, error.message));
    }, 5000);
}

bind(messageForm, async (fields) => {
    const path = activeThread.path;
    const body = fields.get('body').trim();
    if (!body) throw new Error('Enter a message.');
    await postOnce(path + '/messages', { body });
    messageForm.reset();
    await refreshThread();
});

bind(attachmentForm, async (fields) => {
    const path = activeThread.path;
    const file = fields.get('file');
    fields.append('purpose', 'consultation');
    const attachment = await postOnce(path + '/attachments', fields, [file.name, file.size, file.lastModified].join('|'));
    await postOnce(path + '/messages', { attachment_id: attachment.id });
    attachmentForm.reset();
    await refreshThread();
});

endChat?.addEventListener('click', () => {
    if (!window.confirm('End this consultation?')) return;
    busy(endChat, async () => {
        await postOnce(activeThread.path + '/end', {});
        await refreshThread();
    });
});

function button(text, work) {
    const action = document.createElement('button');
    action.className = 'button button-light';
    action.type = 'button';
    action.textContent = text;
    action.addEventListener('click', () => busy(action, work));
    return action;
}

function row(titleText, metaText, actions) {
    const entry = document.createElement('article');
    entry.className = 'order-entry';
    const details = document.createElement('div');
    const title = document.createElement('strong');
    const meta = document.createElement('small');
    title.textContent = titleText;
    meta.textContent = metaText;
    details.append(title, meta);
    entry.append(details, ...actions);
    return entry;
}

function linkButton(text, href) {
    const link = document.createElement('a');
    link.className = 'button button-light';
    link.href = href;
    link.textContent = text;
    return link;
}

async function download(path) {
    const data = await api(path);
    location.href = secureUrl(data.url);
}

const orderGroups = [
    { name: 'Service orders', path: '/service-orders', render: (item) => row(
        label(item.service_type) + ' · ' + money(item.total_minor, item.currency), label(item.status),
        item.status === 'pending_payment' ? [
            button('Review payment', async () => openCheckout(await postOnce('/service-orders/' + item.public_id + '/payment', {}))),
        ] : [],
    ) },
    { name: 'Consultations and advocate reviews', path: '/chat', views: [
        ['', 'All consultations'], ['pending', 'Pending'], ['ongoing', 'Ongoing'], ['history', 'Closed'], ['orders', 'Service orders'],
    ], render: (item) => row(
        item.service_title || item.lawyer?.display_name || item.subcategory?.name || 'Consultation',
        [label(item.type?.name || item.type?.code), label(item.status), item.scheduled_at && new Date(item.scheduled_at).toLocaleString()].filter(Boolean).join(' · '),
        [
            ...(item.type?.code === 'chat' ? [
                ...(item.status === 'pending_payment' ? [button('Review payment', async () => openCheckout(await postOnce('/chat/payment', { consultation_id: item.id })))] : []),
                button(item.is_service_order ? 'Open order' : 'Open chat', () => openThread('chat', item)),
            ] : [linkButton('Continue in app', workspace.dataset.appUrl)]),
            ...(item.status === 'completed' && Number(item.total_minor) > 0 ? [button('Download invoice', async () => {
                const invoice = await api('/chat/' + item.public_id + '/invoice');
                location.href = secureUrl(invoice.download_url);
            })] : []),
        ],
    ) },
    { name: 'Written advice', path: '/written-advice/orders', render: (item) => row(item.subject, label(item.status), [
        button('Open conversation', () => openThread('advice', item)),
        ...(item.deliverable_attachment_id ? [button('Download deliverable', async () => {
            const attachments = await api('/written-advice/orders/' + item.public_id + '/attachments');
            const attachment = attachments.find((entry) => entry.id === item.deliverable_attachment_id);
            location.href = secureUrl(attachment?.url);
        })] : []),
    ]) },
    { name: 'Document analysis and review', path: '/document-analysis/orders', render: (item) => row(
        item.lawyer_review_requested ? 'Expert document review' : 'AI document analysis', label(item.status),
        item.status === 'completed' ? [button('Download report', () => download('/document-analysis/orders/' + item.public_id + '/signed-report'))] : [],
    ) },
    { name: 'Drafting', path: '/drafting/orders', render: (item) => row(label(item.draft_type), label(item.status),
        ['delivered', 'completed'].includes(item.status) ? [button('Download document', () => download('/drafting/orders/' + item.public_id + '/signed-deliverable'))] : [],
    ) },
    { name: 'Payments', path: '/payments', render: (item) => row('Payment · ' + money(item.total_minor, item.currency), label(item.status),
        item.app_only ? [linkButton('View in app', workspace.dataset.appUrl)]
            : ['created', 'pending', 'pending_payment'].includes(item.status) && item.provider !== 'manual' ? [button('Resume payment', () => resumePayment(item))] : [],
    ) },
    { name: 'Saved lawyers', path: '/saved-lawyers', render: (item) => {
        const profile = document.createElement('a');
        profile.className = 'button button-light';
        profile.href = profileTemplate.replace(/\/0$/, '/' + item.id);
        profile.textContent = 'View profile';
        return row(item.display_name, item.practice_city?.name || '', [profile]);
    } },
    { name: 'AI conversations', path: '/ai/conversations', render: (item) => {
        const conversation = document.createElement('a');
        conversation.className = 'button button-light';
        conversation.href = new URL('../legal-services/ai?conversation=' + item.public_id, orders).href;
        conversation.textContent = 'View conversation';
        return row(item.title, label(item.status), [conversation]);
    } },
];

const orderPageRequests = new WeakMap();

async function showOrderPage(group, panel, page = 1, view = '') {
    const request = {};
    orderPageRequests.set(panel, request);
    const query = new URLSearchParams({ page });
    if (view) query.set('view', view);
    let data;
    try {
        data = await api(group.path + '?' + query);
    } catch (error) {
        if (orderPageRequests.get(panel) === request) throw error;
        return;
    }
    if (orderPageRequests.get(panel) !== request) return;
    const items = list(data);
    const rows = items.map(group.render);
    if (!rows.length) {
        const empty = document.createElement('p');
        empty.textContent = 'No records yet.';
        rows.push(empty);
    }
    if (page > 1) rows.push(button('Previous page', () => showOrderPage(group, panel, page - 1, view)));
    const next = data?.links?.next || data?.next_page_url;
    if (next) rows.push(button('Next page', () => showOrderPage(group, panel, page + 1, view)));
    panel.replaceChildren(...rows);
}

if (flow === 'orders') {
    const orderList = find('[data-order-list]');
    find('[data-orders-loading]').hidden = true;
    orderGroups.forEach((group) => {
        const disclosure = document.createElement('details');
        const name = document.createElement('summary');
        const panel = document.createElement('div');
        name.textContent = group.name;
        panel.className = 'data-list';
        disclosure.append(name);
        const filter = group.views ? document.createElement('select') : null;
        if (filter) {
            const field = document.createElement('label');
            field.className = 'field';
            field.textContent = 'Show consultations';
            filter.replaceChildren(...group.views.map(([value, text]) => new Option(text, value)));
            field.append(filter);
            disclosure.append(field);
        }
        disclosure.append(panel);
        const load = () => {
            if (!disclosure.open) return;
            panel.textContent = 'Loading…';
            showOrderPage(group, panel, 1, filter?.value).catch((error) => { panel.textContent = error.message; });
        };
        filter?.addEventListener('change', load);
        disclosure.addEventListener('toggle', load);
        orderList.append(disclosure);
        if (group.views) disclosure.open = true;
    });
}

if (flow === 'ai') {
    const conversation = new URLSearchParams(location.search).get('conversation');
    if (conversation && /^[0-9A-HJKMNP-TV-Z]{26}$/i.test(conversation)) {
        busy(requestForm, async () => {
            const data = await api('/ai/conversations/' + conversation);
            aiConversation = data.conversation.public_id;
            requestForm.elements.language.value = data.conversation.language;
            for (const item of data.messages) {
                appendMessage(find('[data-ai-thread]'), item.role === 'user' ? 'You' : 'AI Legal Assistant', item.body);
            }
            if (data.conversation.status === 'closed') requestForm.hidden = true;
        });
    }
}
