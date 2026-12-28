(() => {
  'use strict';

  const apiFile = new URL('../api/index.php', window.location.href);
  const tokenKey = 'assonora_api_token';
  const token = () => sessionStorage.getItem(tokenKey) || '';
  const esc = (value) => String(value ?? '').replace(/[&<>"']/g, (char) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[char]);
  const parseApiDate = (value) => {
    if (!value) return null;
    if (value instanceof Date) return Number.isNaN(value.getTime()) ? null : value;
    const rawValue = String(value).trim();
    const dateOnly = rawValue.match(/^(\d{4})-(\d{2})-(\d{2})$/);
    if (dateOnly) return new Date(Number(dateOnly[1]), Number(dateOnly[2]) - 1, Number(dateOnly[3]));
    const normalizedValue = /^\d{4}-\d{2}-\d{2} \d{2}:\d{2}/.test(rawValue) ? `${rawValue.replace(' ', 'T')}Z` : rawValue;
    const date = new Date(normalizedValue);
    return Number.isNaN(date.getTime()) ? null : date;
  };
  const formatDate = (value) => {
    const date = parseApiDate(value);
    return date ? new Intl.DateTimeFormat('en-GB', { day: '2-digit', month: 'short', year: 'numeric' }).format(date) : '—';
  };
  const formatDateTime = (value) => {
    const date = parseApiDate(value);
    if (!date) return '—';
    const time = new Intl.DateTimeFormat('en-US', { hour: 'numeric', minute: '2-digit', hour12: true }).format(date).replace(':', '.');
    return `${formatDate(date)} at ${time}`;
  };
  const formatRate = (rate, rateType) => {
    if (rate === null || rate === undefined) return 'Price after inspection';
    const amount = new Intl.NumberFormat('en-IN', { maximumFractionDigits: 2 }).format(Number(rate));
    if (rateType === 'inspection_required') return 'Price after inspection';
    return `${rateType === 'starting_from' ? 'From ' : ''}₹${amount}`;
  };

  const bookingTotalLabel = (booking) => {
    if (booking.service_total_type === 'to_be_confirmed') return 'Price after provider review';
    const total = booking.service_total !== undefined ? booking.service_total : booking.agreed_rate;
    if (total === null || total === undefined) return 'To be confirmed';
    return formatRate(total, booking.service_total_type === 'starting_from' ? 'starting_from' : 'fixed');
  };
  const bookingServiceLines = (booking) => (booking.services || []).map((service) => `<li><span>${esc(service.service_name)}</span><strong>${esc(formatRate(service.rate, service.rate_type))}</strong></li>`).join('');

  async function request(route, options = {}) {
    const url = new URL(apiFile.href);
    url.searchParams.set('route', route);
    for (const [key, value] of Object.entries(options.query || {})) {
      if (value !== '' && value !== null && value !== undefined) url.searchParams.set(key, String(value));
    }
    const headers = new Headers(options.headers || {});
    if (options.body && !(options.body instanceof FormData)) headers.set('Content-Type', 'application/json');
    if (token() && options.auth !== false) headers.set('Authorization', `Bearer ${token()}`);
    const response = await fetch(url, { method: options.method || 'GET', headers, body: options.body instanceof FormData ? options.body : options.body ? JSON.stringify(options.body) : undefined });
    if (response.ok && response.headers.get('content-type')?.includes('application/json')) return response.json();
    const error = response.headers.get('content-type')?.includes('application/json') ? await response.json() : { message: 'The request could not be completed.' };
    if (response.status === 401 && token()) {
      const currentPage = window.location.pathname.split('/').pop();
      const staffPages = new Set(['admin-dashboard.html', 'admin-approvals.html', 'admin-activity.html', 'admin-bookings.html', 'admin-providers.html', 'admin-catalog.html', 'admin-reports.html', 'provider-dashboard.html', 'provider-requests.html', 'provider-request-view.html', 'provider-services.html', 'provider-settings.html', 'provider-account-security.html', 'provider-create.html']);
      const role = sessionStorage.getItem('assonora_user_role') || (staffPages.has(currentPage) ? 'staff' : 'customer');
      const signInPage = role === 'customer' ? 'login.html' : 'staff-login.html';
      sessionStorage.removeItem(tokenKey);
      sessionStorage.removeItem('assonora_customer_name');
      sessionStorage.removeItem('assonora_user_role');
      if (!window.location.pathname.endsWith(`/${signInPage}`)) window.location.href = `${signInPage}?next=${encodeURIComponent(window.location.pathname + window.location.search)}`;
    }
    throw new Error(error.message || 'The request could not be completed.');
  }

  function message(container, text, kind = 'info') {
    if (!container) return;
    let box = container.querySelector('.api-message');
    if (!box) {
      box = document.createElement('p');
      box.className = 'api-message';
      container.prepend(box);
    }
    box.textContent = text;
    box.dataset.kind = kind;
    box.setAttribute('role', kind === 'error' ? 'alert' : 'status');
  }

  function setBusy(button, busy, label = 'Please wait…') {
    if (!button) return;
    if (busy) {
      button.dataset.originalText = button.textContent;
      button.disabled = true;
      button.textContent = label;
    } else {
      button.disabled = false;
      button.textContent = button.dataset.originalText || button.textContent;
    }
  }

  async function upload(file, purpose) {
    const data = new FormData();
    data.append('file', file);
    data.append('purpose', purpose);
    const result = await request('uploads', { method: 'POST', body: data });
    return result.data;
  }

  async function loadHome() {
    const categoryGrid = document.querySelector('.home-category-grid');
    const providerGrid = document.querySelector('.home-provider-grid');
    const [categoryResult, providerResult] = await Promise.all([request('categories', { auth: false }), request('providers', { auth: false })]);
    if (categoryGrid) categoryGrid.innerHTML = categoryResult.data.length ? categoryResult.data.map((item) => `<a class="home-category-card" href="providers.html?category_id=${item.id}"><span class="home-category-icon">${esc(item.icon || item.name.slice(0, 2).toUpperCase())}</span><span><strong>${esc(item.name)}</strong><small>${esc(item.description || 'Browse local providers')}</small></span><b aria-hidden="true">↗</b></a>`).join('') : '<p class="api-empty">No services are listed yet.</p>';
    if (providerGrid) {
      providerGrid.innerHTML = providerResult.data.length ? providerResult.data.slice(0, 4).map((provider) => `<article class="home-provider-card"><div class="home-provider-avatar avatar-sage">${provider.profile_image_path ? `<img src="${esc(new URL(provider.profile_image_path, window.location.href).href)}" alt="">` : esc(provider.full_name.split(/\s+/).map((part) => part[0]).slice(0, 2).join(''))}<span class="home-verified">✓</span></div><div class="home-provider-info"><p class="home-provider-category">${esc(provider.categories || 'Local provider')}</p><h3>${esc(provider.full_name)}</h3><p class="home-provider-meta"><span class="home-stars">★ ${esc(provider.rating)}</span><span>${esc(provider.review_count)} reviews</span></p><p class="home-provider-place">${esc(provider.service_area)}</p></div><div class="home-provider-actions"><a class="home-provider-link" href="provider-profile.html?id=${provider.id}">View</a><a class="home-provider-book" href="book-service.html?provider_id=${provider.id}">Book</a></div></article>`).join('') : '<p class="api-empty">No providers are listed yet. Please check back soon.</p>';
    }
    document.querySelectorAll('.home-search').forEach((form) => form.addEventListener('submit', (event) => {
      event.preventDefault();
      const query = form.querySelector('input')?.value.trim() || '';
      window.location.href = `providers.html?q=${encodeURIComponent(query)}`;
    }));
  }

  async function loadCategories() {
    const grid = document.querySelector('.categories-grid');
    if (!grid) return;
    const categories = (await request('categories', { auth: false })).data;
    const selected = new URLSearchParams(window.location.search).get('category_id');
    grid.innerHTML = categories.length ? categories.map((category) => `<a class="service-card" href="providers.html?category_id=${category.id}"><span class="service-icon" aria-hidden="true">${esc(category.icon || '✦')}</span><span class="service-copy"><strong>${esc(category.name)}</strong><small>${esc(category.description || 'Browse local providers')}</small></span><span class="service-arrow" aria-hidden="true">→</span></a>`).join('') : '<p class="api-empty">No services are listed yet.</p>';
    const total = document.querySelector('.categories-section-heading>span');
    if (total) total.textContent = `${categories.length} local services`;
    if (selected) {
      const category = categories.find((item) => String(item.id) === selected);
      if (category) document.querySelector('.categories-section-heading h2').textContent = category.name;
    }
    const popular = document.querySelector('.categories-popular ol');
    if (popular) popular.innerHTML = categories.length ? categories.slice(0, 5).map((category) => `<li><a href="providers.html?category_id=${category.id}"><span class="popular-icon">${esc(category.icon || '✦')}</span><span>${esc(category.name)}</span><strong>Browse</strong></a></li>`).join('') : '<li><span>No services are listed yet.</span></li>';
  }

  async function loadServicesDirectory() {
    const grid = document.querySelector('.services-directory-grid');
    const form = document.querySelector('#services-search-form');
    const count = document.querySelector('.services-result-count');
    if (!grid || !form) return;

    const [serviceResult, categoryResult] = await Promise.all([
      request('services', { auth: false }),
      request('categories', { auth: false }),
    ]);
    const services = serviceResult.data || [];
    const categories = categoryResult.data || [];
    const input = form.querySelector('input[type="search"]');

    const renderServices = () => {
      const query = input.value.trim().toLowerCase();
      const filteredServices = services.filter((service) => {
        const searchableText = `${service.name} ${service.category_name} ${service.description || ''}`.toLowerCase();
        return searchableText.includes(query);
      });

      count.textContent = query ? `${filteredServices.length} matching services` : `${services.length} services available`;
      grid.innerHTML = filteredServices.length ? filteredServices.map((service) => {
        const category = categories.find((item) => Number(item.id) === Number(service.category_id));
        return `<a class="service-card directory-service-card" href="providers.html?service_id=${service.id}"><span class="service-icon" aria-hidden="true">${esc(category?.icon || '✦')}</span><span class="service-copy"><strong>${esc(service.name)}</strong><small>${esc(service.category_name)}</small><small>${esc(service.description || 'See local providers offering this service.')}</small></span><span class="service-arrow">Find providers <span aria-hidden="true">→</span></span></a>`;
      }).join('') : '<p class="api-empty">No services match that search. Try another service name.</p>';
    };

    form.addEventListener('submit', (event) => event.preventDefault());
    input.addEventListener('input', renderServices);
    renderServices();
  }

  async function loadMobileView() {
    const categories = (await request('categories', { auth: false })).data;
    const list = document.querySelector('.phone-categories');
    if (!list) return;
    list.innerHTML = categories.length
      ? categories.slice(0, 3).map((category) => `<a href="providers.html?category_id=${category.id}"><span>${esc(category.icon || '✦')}</span>${esc(category.name)}</a>`).join('')
      : '<p class="api-empty">No services are listed yet.</p>';
  }
  async function loadProviders() {
    const list = document.querySelector('.showcase-provider-list');
    if (!list) return;
    const params = new URLSearchParams(window.location.search);
    const [result, categories, serviceResult] = await Promise.all([request('providers', { auth: false, query: { category_id: params.get('category_id'), service_id: params.get('service_id'), q: params.get('q'), sort: params.get('sort') || 'rating' } }), request('categories', { auth: false }), request('services', { auth: false })]);
    const categoryItems = categories.data || [];
    const serviceItems = serviceResult.data || [];
    const categoryFilter = document.querySelector('#provider-category-filter');
    const serviceFilter = document.querySelector('#provider-service-filter');
    const requestedService = serviceItems.find((item) => String(item.id) === params.get('service_id'));
    let selectedCategoryId = params.get('category_id') || String(requestedService?.category_id || '');
    if (categoryFilter && serviceFilter) {
      categoryFilter.innerHTML = '<option value="">All categories</option>' + categoryItems.map((category) => `<option value="${category.id}">${esc(category.name)}</option>`).join('');
      categoryFilter.value = selectedCategoryId;

      const updateServiceOptions = () => {
        const matchingServices = serviceItems.filter((service) => String(service.category_id) === categoryFilter.value);
        serviceFilter.disabled = !categoryFilter.value;
        serviceFilter.innerHTML = categoryFilter.value
          ? '<option value="">All services in this category</option>' + matchingServices.map((service) => `<option value="${service.id}">${esc(service.name)}</option>`).join('')
          : '<option value="">Choose a category first</option>';
        serviceFilter.value = matchingServices.some((service) => String(service.id) === params.get('service_id')) ? params.get('service_id') : '';
      };

      updateServiceOptions();
      categoryFilter.addEventListener('change', () => {
        if (categoryFilter.value) params.set('category_id', categoryFilter.value);
        else params.delete('category_id');
        params.delete('service_id');
        window.location.search = params.toString();
      });
      serviceFilter.addEventListener('change', () => {
        if (serviceFilter.value) params.set('service_id', serviceFilter.value);
        else params.delete('service_id');
        window.location.search = params.toString();
      });
    }
    const heading = document.querySelector('.showcase-listing-head h1');
    let breadcrumbLabel = 'All providers';
    if (heading) {
      const category = categoryItems.find((item) => String(item.id) === selectedCategoryId);
      const service = requestedService;
      breadcrumbLabel = service?.name || category?.name || 'All providers';
      heading.textContent = service ? `${service.name} providers in Assonora` : category ? `${category.name} providers in Assonora` : 'Local providers in Assonora';
    }
    const breadcrumb = document.querySelector('.providers-current-crumb');
    if (breadcrumb) breadcrumb.textContent = breadcrumbLabel;
    const sort = document.querySelector('.showcase-sort select');
    if (sort) {
      sort.value = params.get('sort') || 'rating';
      sort.onchange = () => {
        params.set('sort', sort.value);
        window.location.search = params.toString();
      };
    }
    let search = list.querySelector('.directory-search');
    if (!search) {
      search = document.createElement('form');
      search.className = 'directory-search';
      search.innerHTML = '<label><span class="visually-hidden">Search providers</span><input type="search" name="q" placeholder="Search providers or location"></label><button type="submit">Search</button>';
      list.before(search);
    }
    search.querySelector('input').value = params.get('q') || '';
    search.addEventListener('submit', (event) => {
      event.preventDefault();
      params.set('q', search.querySelector('input').value.trim());
      window.location.search = params.toString();
    }, { once: true });
    list.querySelectorAll('.directory-provider-card,.showcase-pagination,.directory-empty,.api-empty').forEach((node) => node.remove());
    if (!list.dataset.cardNavigationReady) {
      list.addEventListener('click', (event) => {
        const card = event.target.closest('.directory-provider-card');
        if (card && !event.target.closest('a, button')) window.location.href = card.dataset.providerUrl;
      });
      list.dataset.cardNavigationReady = 'true';
    }
    const providers = result.data || [];
    if (!providers.length) {
      list.insertAdjacentHTML('afterbegin', '<p class="api-empty directory-empty">No providers match yet. Try another service or search.</p>');
      return;
    }
    providers.forEach((provider) => {
      const initials = provider.full_name.split(/\s+/).map((part) => part[0]).slice(0, 2).join('');
      const startingPrice = provider.starting_price === null || provider.starting_price === undefined
        ? 'Price after inspection'
        : `From ${formatRate(provider.starting_price, 'fixed')}`;
      list.insertAdjacentHTML('beforeend', `<article class="home-provider-card directory-provider-card" data-provider-url="provider-profile.html?id=${provider.id}"><div class="home-provider-avatar avatar-sage">${provider.profile_image_path ? `<img src="${esc(new URL(provider.profile_image_path, window.location.href).href)}" alt="">` : esc(initials)}<span class="home-verified" aria-label="Verified provider">✓</span></div><div class="home-provider-info"><p class="home-provider-category">${esc(provider.categories || 'Local provider')}</p><h3>${esc(provider.full_name)}</h3><p class="home-provider-meta"><span class="home-stars">★ ${esc(provider.rating)}</span><span>${esc(provider.review_count)} reviews</span></p><p class="home-provider-place">${esc(provider.service_area || 'Assonora, Goa')}</p><p class="home-provider-price">${esc(startingPrice)}</p></div><div class="home-provider-actions"><a class="home-provider-link" href="provider-profile.html?id=${provider.id}">View</a><a class="home-provider-book" href="book-service.html?provider_id=${provider.id}">Book</a></div></article>`);
    });
  }

  async function loadProfile() {
    if (token()) {
      try {
        const account = (await request('auth/me')).data.user;
        if (account.role === 'provider') mountProviderSidebar(account);
      } catch { /* Public profile details remain available when session lookup fails. */ }
    }
    const id = new URLSearchParams(window.location.search).get('id');
    if (!id) {
      document.querySelector('.profile-layout')?.replaceChildren(Object.assign(document.createElement('p'), { textContent: 'Choose a provider from the service directory to view their profile.' }));
      return;
    }
    const [profileResult, reviewResult] = await Promise.all([
      request(`providers/${encodeURIComponent(id)}`, { auth: false }),
      request('reviews', { auth: false, query: { provider_id: id } }),
    ]);
    const profile = profileResult.data;
    const reviews = reviewResult.data || [];
    const providerCategories = [...new Set((profile.services || []).map((service) => service.category_name).filter(Boolean))];
    const name = profile.full_name || 'Local provider';
    document.title = `${name} | Assonora Local Services`;
    document.querySelector('.profile-name h1').textContent = name;
    document.querySelector('.profile-current-name').textContent = name;
    document.querySelector('.profile-provider-category').textContent = providerCategories.join(' · ') || profile.provider_category_name || 'Local provider';
    document.querySelector('.profile-details').textContent = `${profile.experience_years || 0} years experience`;
    document.querySelector('.profile-name .showcase-rating').innerHTML = `★ ${esc(profile.rating ?? 0)} <span>(${esc(profile.review_count ?? reviews.length)} reviews)</span>`;
    document.querySelector('.profile-rating').textContent = `★ ${esc(profile.rating ?? 0)}`;
    document.querySelector('.review-count').textContent = `(${esc(profile.review_count ?? reviews.length)})`;
    document.querySelector('.profile-about>p:not(.categories-eyebrow)').textContent = profile.bio || 'This provider has not added a profile description yet.';
    const facts = document.querySelectorAll('.profile-facts span');
    facts[0].innerHTML = `⌖ <strong>${esc(profile.service_area || 'Service area not listed')}</strong>`;
    facts[1].innerHTML = `◷ <strong>${esc(profile.experience_years || 0)} years experience</strong>`;
    facts[2].innerHTML = `✓ <strong>${profile.verification_status === 'verified' ? 'Identity verified' : 'Verification pending'}</strong>`;
    const serviceList = document.querySelector('.profile-services ul');
    serviceList.innerHTML = (profile.services || []).map((service) => `<li><strong>${esc(service.service_name)}</strong> · ${esc(formatRate(service.rate, service.rate_type))}</li>`).join('') || '<li>No services have been added yet.</li>';
    const bookingLink = document.querySelector('.profile-book-top');
    if (bookingLink) bookingLink.href = `book-service.html?provider_id=${profile.id}`;
    if (profile.profile_image_path) {
      const avatar = document.querySelector('.profile-avatar');
      avatar.innerHTML = `<img src="${esc(new URL(profile.profile_image_path, window.location.href).href)}" alt="${esc(name)}">`;
    } else {
      document.querySelector('.profile-avatar').textContent = name.split(/\s+/).map((part) => part[0]).slice(0, 2).join('').toUpperCase();
    }
    const reviewHost = document.querySelector('.profile-reviews');
    const reviewRows = reviews.length ? reviews.map((review) => `<article class="review-item"><span class="review-avatar">${esc(review.customer_name.split(/\s+/).map((part) => part[0]).slice(0, 2).join(''))}</span><div><strong>${esc(review.customer_name)} <span class="showcase-rating">${'★'.repeat(Number(review.rating))} ${esc(review.rating)}.0</span></strong><p>${esc(review.review_text || 'No written comment.')}</p><small>${esc(formatDateTime(review.created_at))}</small></div></article>`).join('') : '<p class="api-empty">No reviews have been submitted yet.</p>';
    reviewHost.querySelector('.api-empty')?.remove();
    reviewHost.insertAdjacentHTML('beforeend', reviewRows);
  }
  async function loadBooking() {
    const form = document.querySelector('.booking-form');
    if (!form || !await requireRole('customer')) return;
    const query = new URLSearchParams(window.location.search);
    const providerId = query.get('provider_id');
    const submitButton = form.querySelector('button[type="submit"]');
    if (!providerId || !/^[1-9]\d*$/.test(providerId)) {
      message(form, 'Choose a valid provider from the service directory before requesting a service.', 'error');
      if (submitButton) submitButton.disabled = true;
      return;
    }

    let profile;
    try {
      profile = (await request(`providers/${encodeURIComponent(providerId)}`, { auth: false })).data;
    } catch (error) {
      message(form, error.message || 'We could not load this provider. Please return to the directory and choose another provider.', 'error');
      form.querySelector('.booking-provider strong').textContent = 'Provider unavailable';
      form.querySelector('.booking-provider small').textContent = 'Please return to the directory and choose another provider.';
      if (submitButton) submitButton.disabled = true;
      return;
    }

    const serviceSelect = document.createElement('select');
    serviceSelect.name = 'provider_service_id';
    serviceSelect.required = true;
    serviceSelect.setAttribute('aria-label', 'Service');
    serviceSelect.innerHTML = '<option value="">Choose a service</option>' + (profile.services || []).map((service) => `<option value="${service.id}">${esc(service.service_name)} — ${esc(formatRate(service.rate, service.rate_type))}</option>`).join('');
    const servicePlaceholder = form.querySelector('.booking-service-placeholder');
    serviceSelect.multiple = true;
    serviceSelect.size = Math.min(6, Math.max(3, (profile.services || []).length));
    serviceSelect.required = false;
    serviceSelect.hidden = true;
    serviceSelect.options[0].disabled = true;
    serviceSelect.options[0].selected = false;
    const servicePicker = document.createElement('div');
    servicePicker.className = 'booking-service-picker';
    servicePicker.append(serviceSelect);
    const serviceChoices = document.createElement('div');
    serviceChoices.className = 'booking-service-options';
    serviceChoices.innerHTML = (profile.services || []).map((service) => `<label class="booking-service-option"><input type="checkbox" value="${esc(service.id)}"><span><strong>${esc(service.service_name)}</strong><small>${service.rate_type === 'inspection_required' ? 'Provider will confirm the price after inspection' : service.rate_type === 'starting_from' ? 'Starting price' : 'Fixed price'}</small></span><b>${esc(formatRate(service.rate, service.rate_type))}</b></label>`).join('');
    servicePicker.append(serviceChoices);
    const totalSummary = document.createElement('div');
    totalSummary.className = 'booking-service-total';
    totalSummary.innerHTML = '<span>Selected services</span><strong class="booking-selected-count">0</strong><span>Combined total</span><strong class="booking-selected-total">Choose services</strong>';
    servicePicker.append(totalSummary);
    if (servicePlaceholder) servicePlaceholder.replaceWith(servicePicker);
    const updateBookingTotal = () => {
      const selectedServices = Array.from(serviceSelect.selectedOptions)
        .map((option) => profile.services.find((service) => Number(service.id) === Number(option.value)))
        .filter(Boolean);
      totalSummary.querySelector('.booking-selected-count').textContent = String(selectedServices.length);
      if (selectedServices.length === 0) {
        totalSummary.querySelector('.booking-selected-total').textContent = 'Choose services';
        return;
      }
      if (selectedServices.some((service) => service.rate_type === 'inspection_required')) {
        totalSummary.querySelector('.booking-selected-total').textContent = 'Price after provider review';
        return;
      }
      const amount = selectedServices.reduce((sum, service) => sum + Number(service.rate || 0), 0);
      totalSummary.querySelector('.booking-selected-total').textContent = formatRate(amount, selectedServices.some((service) => service.rate_type === 'starting_from') ? 'starting_from' : 'fixed');
    };
    serviceChoices.addEventListener('change', (event) => {
      const checkbox = event.target.closest('input[type="checkbox"]');
      if (!checkbox) return;
      const option = Array.from(serviceSelect.options).find((serviceOption) => serviceOption.value === checkbox.value);
      if (option) option.selected = checkbox.checked;
      updateBookingTotal();
    });
    if (!profile.services?.length) {
      message(form, 'This provider has not added any bookable services yet.', 'error');
      if (submitButton) submitButton.disabled = true;
    }

    const descriptionInput = form.querySelector('#problem-description');
    const dateInput = form.querySelector('#preferred-date');
    const timeInput = form.querySelector('#preferred-time');
    const addressInput = form.querySelector('#service-address');
    const localToday = new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Kolkata' }).format(new Date());
    if (dateInput) {
      dateInput.min = localToday;
      if (!dateInput.value || dateInput.value < localToday) dateInput.value = localToday;
    }

    form.querySelector('.booking-provider strong').textContent = profile.full_name;
    form.querySelector('.booking-provider small').textContent = `${profile.business_name || 'Local provider'} · ${profile.service_area}`;
    const providerCrumb = document.querySelector('.booking-provider-crumb');
    if (providerCrumb) {
      providerCrumb.textContent = profile.full_name;
      providerCrumb.href = `provider-profile.html?id=${profile.id}`;
    }
    form.querySelector('.booking-provider .showcase-verified').textContent = profile.verification_status === 'verified' ? '✓ Verified' : 'Provider';
    form.querySelector('.showcase-lead').textContent = `Send a service request to ${profile.full_name}. You can confirm the details together later.`;

    form.addEventListener('submit', async (event) => {
      event.preventDefault();
      if (!token()) {
        window.location.href = `login.html?reason=service-request&next=${encodeURIComponent(window.location.pathname + window.location.search)}`;
        return;
      }
      if (!form.reportValidity()) return;
      const selectedServiceIds = Array.from(serviceSelect.selectedOptions)
        .map((option) => Number(option.value))
        .filter((serviceId) => serviceId > 0);
      if (selectedServiceIds.length === 0) {
        message(form, 'Choose at least one service for this booking.', 'error');
        serviceSelect.focus();
        return;
      }
      const button = submitButton;
      setBusy(button, true, 'Sending request…');
      try {
        const result = await request('bookings', { method: 'POST', body: {
          provider_id: Number(providerId),
          provider_service_ids: selectedServiceIds,
          problem_description: descriptionInput.value.trim(),
          service_address: addressInput.value.trim(),
          preferred_at: `${dateInput.value}T${timeInput.value}`,
        } });
        form.innerHTML = `<div class="booking-success"><span>✓</span><p class="categories-eyebrow">REQUEST SENT</p><h1>Your request is on its way.</h1><p>Booking <strong>${esc(result.data.booking_code)}</strong> has been sent to ${esc(profile.full_name)}. You’ll see the provider’s response in your bookings and notifications.</p><a class="showcase-action showcase-primary" href="customer-dashboard.html">View my bookings →</a></div>`;
      } catch (error) {
        message(form, error.message, 'error');
        setBusy(button, false);
      }
    });
  }
  async function requireRole(role) {
    if (!token()) {
      const signInPage = role === 'customer' ? 'login.html' : 'staff-login.html';
      window.location.href = `${signInPage}?next=${encodeURIComponent(window.location.pathname + window.location.search)}`;
      return false;
    }
    try {
      const { data } = await request('auth/me');
      if (data.user.role !== role) {
        window.location.href = data.user.role === 'admin' ? 'admin-dashboard.html' : data.user.role === 'provider' ? 'provider-dashboard.html' : 'customer-dashboard.html';
        return false;
      }
      if (role === 'admin') mountAdminSidebar();
      if (role === 'provider') mountProviderSidebar(data.user);
    } catch {
      return false;
    }
    return true;
  }

  function mountAdminSidebar() {
    const shell = document.querySelector('main.showcase-shell');
    if (!shell || shell.dataset.adminSidebarMounted === 'true') return;
    shell.dataset.adminSidebarMounted = 'true';
    shell.classList.add('admin-shell');
    shell.querySelector('.categories-footer')?.remove();
    const header = shell.querySelector('.categories-header') || document.createElement('header');
    header.className = 'categories-header admin-common-header';
    header.innerHTML = `<div class="categories-header-actions admin-common-actions"><span class="admin-header-user">Admin</span><button class="categories-login signout-button admin-icon-button" type="button" aria-label="Sign out" title="Sign out"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M10 17l5-5-5-5M15 12H3m9-7h5a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2h-5"/></svg></button></div>`;
    if (!header.parentElement) shell.prepend(header);
    const page = window.location.pathname.split('/').pop();
    const items = [
      ['admin-dashboard.html', 'Dashboard', page === 'admin-dashboard.html'],
      ['admin-approvals.html', 'Provider approvals', page === 'admin-approvals.html'],
      ['admin-activity.html', 'Recent activity', page === 'admin-activity.html'],
      ['admin-bookings.html', 'Bookings', page === 'admin-bookings.html'],
      ['admin-providers.html', 'Providers', page === 'admin-providers.html'],
      ['provider-create.html', 'Register provider', page === 'provider-create.html'],
      ['admin-catalog.html', 'Services and rates', page === 'admin-catalog.html'],
      ['admin-reports.html', 'Community reports', page === 'admin-reports.html'],
    ];
    const sidebar = document.createElement('aside');
    sidebar.className = 'admin-sidebar';
    sidebar.setAttribute('aria-label', 'Admin navigation');
    sidebar.innerHTML = `<a class="admin-sidebar-brand" href="admin-dashboard.html"><span class="admin-sidebar-mark">A</span><span><strong>Assonora</strong><small>ADMIN WORKSPACE</small></span></a><p class="admin-sidebar-label">OPERATIONS</p><nav>${items.map(([href, label, active]) => `<a href="${href}" class="${active ? 'is-current' : ''}" ${active ? 'aria-current="page"' : ''}>${label}</a>`).join('')}</nav><div class="admin-sidebar-foot"><span>Administrator access</span></div>`;
    const content = document.createElement('div');
    content.className = 'admin-workspace-main';
    while (shell.firstChild) content.append(shell.firstChild);
    const layout = document.createElement('div');
    layout.className = 'admin-workspace-layout';
    layout.append(sidebar, content);
    shell.append(layout);
    setUpSignOut();
    showNotifications();
  }

  function mountProviderSidebar(user) {
    const shell = document.querySelector('main.showcase-shell');
    if (!shell || shell.dataset.providerSidebarMounted === 'true') return;
    shell.dataset.providerSidebarMounted = 'true';
    shell.classList.add('provider-shell');
    const header = shell.querySelector('.categories-header') || document.createElement('header');
    header.className = 'categories-header provider-common-header';
    header.innerHTML = `<div class="categories-header-actions provider-common-actions"><span class="provider-header-name">${esc(user.full_name || 'Provider')}</span><button class="categories-login signout-button provider-icon-button" type="button" aria-label="Sign out" title="Sign out"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M10 17l5-5-5-5M15 12H3m9-7h5a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2h-5"/></svg></button></div>`;
    if (!header.parentElement) shell.prepend(header);
    const page = window.location.pathname.split('/').pop();
    const hash = window.location.hash;
    const items = [
      ['provider-dashboard.html', 'Dashboard', page === 'provider-dashboard.html' && !hash],
      ['provider-requests.html', 'Service requests', page === 'provider-requests.html' || page === 'provider-request-view.html'],
      ['provider-services.html', 'Services and rates', page === 'provider-services.html'],
      ['provider-settings.html', 'Edit profile', page === 'provider-settings.html'],
      ['provider-account-security.html', 'Account security', page === 'provider-account-security.html'],
    ];
    const sidebar = document.createElement('aside');
    sidebar.className = 'admin-sidebar provider-sidebar';
    sidebar.setAttribute('aria-label', 'Provider navigation');
    sidebar.innerHTML = `<a class="admin-sidebar-brand" href="provider-dashboard.html"><span class="admin-sidebar-mark">A</span><span><strong>Assonora</strong><small>PROVIDER WORKSPACE</small></span></a><p class="admin-sidebar-label">MY WORK</p><nav>${items.map(([href, label, active]) => `<a href="${href}" class="${active ? 'is-current' : ''}" ${active ? 'aria-current="page"' : ''}>${label}</a>`).join('')}</nav><div class="admin-sidebar-foot"><span>Provider account</span></div>`;
    const content = document.createElement('div');
    content.className = 'admin-workspace-main';
    while (shell.firstChild) content.append(shell.firstChild);
    const layout = document.createElement('div');
    layout.className = 'admin-workspace-layout';
    layout.append(sidebar, content);
    shell.append(layout);
    setUpSignOut();
    showNotifications();
  }

  async function loadProviderDashboard() {
    if (!await requireRole('provider')) return;
    const [dashboardResult, accountResult, bookingsResult] = await Promise.all([request('dashboard'), request('auth/me'), request('bookings')]);
    const data = dashboardResult.data;
    const account = accountResult.data.user;
    const heading = document.querySelector('.provider-dashboard-title');
    if (heading) heading.textContent = `Welcome, ${account.full_name}`;
    const dateHeading = document.querySelector('.provider-dashboard-date');
    if (dateHeading) dateHeading.textContent = formatDate(new Date());
    const publicLink = document.querySelector('.provider-public-link');
    if (publicLink) publicLink.href = `provider-profile.html?id=${account.id}`;
    const cards = document.querySelectorAll('.metric-card>strong');
    [data.summary.profile_views_30_days, data.summary.awaiting_response, data.summary.completed_bookings, data.summary.average_rating].forEach((value, index) => { if (cards[index]) cards[index].textContent = value ?? 0; });
    const activeList = document.querySelector('.provider-dashboard-active-list');
    const activeBookings = bookingsResult.data.filter((booking) => ['accepted', 'on_the_way', 'in_progress'].includes(booking.status));
    const nextSteps = {
      accepted: { status: 'on_the_way', label: 'Mark on the way' },
      on_the_way: { status: 'in_progress', label: 'Start work' },
      in_progress: { status: 'completed', label: 'Mark completed' },
    };
    activeList.innerHTML = activeBookings.length ? activeBookings.map((booking) => {
      const nextStep = nextSteps[booking.status];
      return `<article class="provider-active-card"><div class="provider-active-summary"><p class="categories-eyebrow">${esc(booking.booking_code)}</p><h3>${esc(booking.service_name)} <span>for</span> ${esc(booking.customer_name)}</h3><p>${esc(formatDateTime(booking.preferred_at))} · ${esc(booking.service_address)}</p><p class="provider-active-total">Service total: <strong>${esc(bookingTotalLabel(booking))}</strong></p><span class="admin-status-pill status-${esc(booking.status)}">${esc(booking.status.replaceAll('_', ' '))}</span></div><div class="provider-active-actions"><a class="provider-active-view" href="provider-request-view.html?id=${encodeURIComponent(booking.id)}">View details</a><button class="showcase-submit provider-work-action" type="button" data-active-booking="${booking.id}" data-next-status="${nextStep.status}">${nextStep.label}</button></div></article>`;
    }).join('') : '<p class="api-empty">No approved requests are in progress right now. New requests are available in the service requests list.</p>';
    activeList.onclick = async (event) => {
      const button = event.target.closest('[data-active-booking]');
      if (!button) return;
      button.disabled = true;
      const originalLabel = button.textContent;
      button.textContent = 'Saving…';
      try {
        await request(`bookings/${encodeURIComponent(button.dataset.activeBooking)}`, { method: 'PATCH', body: { status: button.dataset.nextStatus } });
        await loadProviderDashboard();
      } catch (error) {
        message(activeList, error.message, 'error');
        button.disabled = false;
        button.textContent = originalLabel;
      }
    };
    await showNotifications();
  }

  async function loadProviderRequests() {
    if (!await requireRole('provider')) return;
    const host = document.querySelector('.provider-requests-list');
    const count = document.querySelector('.provider-requests-count');
    const statusFilter = document.querySelector('.provider-request-status-filter');
    const result = await request('bookings');
    const bookings = result.data;
    const query = new URLSearchParams(window.location.search);
    const allowedStatuses = new Set(['all', 'requested', 'accepted', 'declined', 'on_the_way', 'in_progress', 'completed', 'cancelled']);
    const initialStatus = allowedStatuses.has(query.get('status')) ? query.get('status') : 'all';
    statusFilter.value = initialStatus;
    const renderRequests = () => {
      const selectedStatus = statusFilter.value;
      const filteredBookings = selectedStatus === 'all' ? bookings : bookings.filter((booking) => booking.status === selectedStatus);
      if (count) count.textContent = selectedStatus === 'all'
        ? `${bookings.length} request${bookings.length === 1 ? '' : 's'}`
        : `${filteredBookings.length} of ${bookings.length} requests`;
      host.innerHTML = filteredBookings.length ? filteredBookings.map((booking) => `
        <article class="provider-request-card">
          <div class="provider-request-main">
            <p class="categories-eyebrow">${esc(booking.booking_code)}</p>
            <h2>${esc(booking.service_name)}</h2>
            <p class="provider-request-customer">${esc(booking.customer_name)} <span>·</span> ${esc(booking.customer_phone || 'No phone provided')}</p>
            <p class="provider-request-meta">Requested for ${esc(formatDateTime(booking.preferred_at))} · ${esc(booking.service_address)}</p>
          </div>
          <div class="provider-request-side">
            <span class="admin-status-pill status-${esc(booking.status)}">${esc(booking.status.replaceAll('_', ' '))}</span>
            <span class="provider-request-list-cost"><small>Service total</small><strong>${esc(bookingTotalLabel(booking))}</strong></span>
            <a class="showcase-action" href="provider-request-view.html?id=${encodeURIComponent(booking.id)}">View</a>
          </div>
        </article>`).join('') : `<p class="api-empty">${selectedStatus === 'all' ? 'No service requests have arrived yet. New customer requests will appear here.' : `There are no ${esc(selectedStatus.replaceAll('_', ' '))} requests.`}</p>`;
    };
    statusFilter.addEventListener('change', () => {
      const nextQuery = new URLSearchParams(window.location.search);
      if (statusFilter.value === 'all') nextQuery.delete('status');
      else nextQuery.set('status', statusFilter.value);
      const queryString = nextQuery.toString();
      const nextUrl = `${window.location.pathname}${queryString ? `?${queryString}` : ''}`;
      window.history.replaceState(null, '', nextUrl);
      renderRequests();
    });
    renderRequests();
    await showNotifications();
  }

  async function loadProviderRequestView() {
    if (!await requireRole('provider')) return;
    const host = document.querySelector('.provider-request-detail');
    const id = new URLSearchParams(window.location.search).get('id');
    if (!id || !/^\d+$/.test(id)) throw new Error('This service request could not be found.');
    const booking = (await request(`bookings/${encodeURIComponent(id)}`)).data;
    const requestFact = (label, value) => `<div><dt>${esc(label)}</dt><dd>${esc(value || 'Not provided')}</dd></div>`;
    const photoField = booking.customer_photo_path
      ? `<a href="${esc(booking.customer_photo_path)}" data-request-photo>View attached photo</a>`
      : 'No photo attached';
    const statusActions = booking.status === 'requested'
      ? '<div class="provider-request-actions"><button class="showcase-submit" type="button" data-request-status="accepted">Approve request</button><button class="provider-decline-button" type="button" data-request-status="declined">Decline request</button></div>'
      : '<p class="provider-request-response-note">You have already responded to this request.</p>';
    host.innerHTML = `<header class="provider-request-detail-heading"><div class="provider-request-title-group"><span class="provider-request-title-mark" aria-hidden="true">SR</span><div><p class="categories-eyebrow">SERVICE REQUEST · ${esc(booking.booking_code)}</p><h1>${esc(booking.service_name)}</h1><p class="provider-request-title-subtitle">Requested by ${esc(booking.customer_name)}</p></div></div><span class="admin-status-pill status-${esc(booking.status)}">${esc(booking.status.replaceAll('_', ' '))}</span></header><div class="provider-request-detail-layout"><div class="provider-request-detail-main"><section class="provider-request-cost-highlight"><div><p class="categories-eyebrow">SERVICE TOTAL</p><span>Combined amount for selected services</span></div><strong>${esc(bookingTotalLabel(booking))}</strong></section><section class="provider-request-info-card"><p class="categories-eyebrow">SERVICE DETAILS</p><h2>What the customer needs</h2><dl class="provider-request-facts">${requestFact('Services', booking.service_name)}${requestFact('Assigned provider', booking.provider_name)}</dl><ul class="booking-service-line-list">${bookingServiceLines(booking)}</ul></section><section class="provider-request-info-card provider-request-description-card"><p class="categories-eyebrow">CUSTOMER NOTES</p><h2>Request information</h2><p>${esc(booking.problem_description || 'The customer did not add extra details.')}</p><div class="provider-request-attachment"><span>Attachment</span><strong>${photoField}</strong></div>${booking.provider_note ? `<div class="provider-request-provider-note"><span>Your response note</span><p>${esc(booking.provider_note)}</p></div>` : ''}</section></div><aside class="provider-request-detail-aside"><section class="provider-request-info-card"><p class="categories-eyebrow">CUSTOMER</p><h2>${esc(booking.customer_name)}</h2><dl class="provider-request-facts provider-request-facts-stack">${requestFact('Phone number', booking.customer_phone)}${requestFact('Service address', booking.service_address)}</dl></section><section class="provider-request-info-card"><p class="categories-eyebrow">SCHEDULE</p><h2>Appointment details</h2><dl class="provider-request-facts provider-request-facts-stack">${requestFact('Requested date and time', formatDateTime(booking.preferred_at))}${requestFact('Request received', formatDateTime(booking.created_at))}</dl></section><section class="provider-request-response-card"><p class="categories-eyebrow">YOUR RESPONSE</p><h2>${booking.status === 'requested' ? 'Choose what happens next' : `Request ${esc(booking.status.replaceAll('_', ' '))}`}</h2>${statusActions}</section></aside></div>`;
    host.onclick = async (event) => {
      const photoLink = event.target.closest('[data-request-photo]');
      if (photoLink) {
        event.preventDefault();
        const previewWindow = window.open('', '_blank');
        try {
          const response = await fetch(photoLink.href, { headers: { Authorization: `Bearer ${token()}` } });
          if (!response.ok) throw new Error('The customer photo could not be opened.');
          const previewUrl = URL.createObjectURL(await response.blob());
          if (previewWindow) {
            previewWindow.location.href = previewUrl;
          } else {
            window.location.href = previewUrl;
          }
        } catch (error) {
          previewWindow?.close();
          message(host, error.message, 'error');
        }
        return;
      }
      const button = event.target.closest('[data-request-status]');
      if (!button) return;
      const status = button.dataset.requestStatus;
      if (status === 'declined' && !window.confirm('Decline this service request?')) return;
      host.querySelectorAll('[data-request-status]').forEach((action) => { action.disabled = true; });
      try {
        await request(`bookings/${encodeURIComponent(id)}`, { method: 'PATCH', body: { status } });
        window.location.href = 'provider-requests.html?updated=' + encodeURIComponent(status);
      } catch (error) {
        message(host, error.message, 'error');
        host.querySelectorAll('[data-request-status]').forEach((action) => { action.disabled = false; });
      }
    };
    await showNotifications();
  }

  async function renderProviderRates() {
    const host = document.querySelector('.provider-services-host');
    if (!host) return;
    const [servicesResult, categoriesResult, profileResult] = await Promise.all([request('providers/me/services'), request('services', { auth: false }), request('providers/me')]);
    const panel = document.createElement('section');
    panel.className = 'showcase-panel rate-editor';
    panel.id = 'provider-rates';
    panel.innerHTML = '<div class="showcase-panel-heading"><div><p class="categories-eyebrow">Your public price list</p><h2>Services and rates</h2></div></div><div class="rate-rows"></div><button class="showcase-action rate-add" type="button">+ Add service</button><button class="showcase-submit rate-save" type="button">Save services and rates →</button>';
    host.replaceChildren(panel);
    const rows = panel.querySelector('.rate-rows');
    const existing = servicesResult.data;
    const providerCategoryId = profileResult.data.provider_category_id ?? existing[0]?.provider_category_id ?? existing[0]?.category_id;
    const categoryServices = categoriesResult.data.filter((service) => String(service.category_id) === String(providerCategoryId));
    function addRateRow(item = null) {
      const row = document.createElement('div');
      row.className = 'rate-edit-row';
      row.innerHTML = `<select aria-label="Service">${categoryServices.map((service) => `<option value="${service.id}" ${String(item?.service_id) === String(service.id) ? 'selected' : ''}>${esc(service.name)}</option>`).join('')}</select><input aria-label="Rate" type="number" min="0" step="0.01" value="${item ? esc(item.rate) : ''}" placeholder="Rate"><select aria-label="Rate type"><option value="fixed">Fixed</option><option value="starting_from">Starting from</option><option value="inspection_required">After inspection</option></select><button class="tiny-button reject" type="button">Remove</button>`;
      if (item) row.querySelectorAll('select')[1].value = item.rate_type;
      row.querySelector('button').addEventListener('click', () => row.remove());
      rows.append(row);
    }
    existing.filter((item) => String(item.category_id) === String(providerCategoryId)).forEach(addRateRow);
    const addButton = panel.querySelector('.rate-add');
    addButton.disabled = categoryServices.length === 0;
    if (categoryServices.length === 0) {
      message(panel, 'Your service category could not be found. Please contact the administrator.', 'error');
    } else {
      addButton.addEventListener('click', () => addRateRow());
    }
    panel.querySelector('.rate-save').addEventListener('click', async (event) => {
      const items = [...rows.querySelectorAll('.rate-edit-row')].map((row) => ({ service_id: Number(row.querySelector('select').value), rate: Number(row.querySelector('input').value), rate_type: row.querySelectorAll('select')[1].value }));
      try { await request('providers/me/services', { method: 'PUT', body: { services: items } }); message(panel, 'Your services and rates were saved.'); }
      catch (error) { message(panel, error.message, 'error'); }
    });
  }

  async function loadProviderServices() {
    if (!await requireRole('provider')) return;
    await renderProviderRates();
    await showNotifications();
  }

  async function loadAdminDashboard() {
    if (!await requireRole('admin')) return;
    const data = (await request('dashboard')).data;
    const values = [data.summary.users, data.summary.providers, data.summary.bookings, data.summary.average_rating];
    document.querySelectorAll('.metric-card>strong').forEach((node, index) => { node.textContent = values[index] ?? 0; });
    const growthChart = document.querySelector('.growth-chart');
    if (growthChart) {
      const growth = data.growth || [];
      growthChart.setAttribute('aria-label', 'User registrations by month');
      growthChart.innerHTML = growth.length
        ? `<div class="chart-y"><span>${Math.max(...growth.map((item) => Number(item.users)), 0)}</span><span>0</span></div><div class="chart-area"><div class="chart-points">${growth.map((item) => `<span title="${esc(item.users)} users">${esc(item.month)}<small>${esc(item.users)}</small></span>`).join('')}</div></div>`
        : '<p class="api-empty">No registration history yet.</p>';
    }
    await showNotifications();
  }

  async function loadAdminApprovals() {
    if (!await requireRole('admin')) return;
    const data = (await request('dashboard')).data;
    const pendingList = document.querySelector('.admin-provider-list');
    const count = document.querySelector('.admin-approval-count');
    if (!pendingList) return;
    if (count) count.textContent = `${data.pending_providers.length} awaiting review`;
    pendingList.innerHTML = data.pending_providers.length ? data.pending_providers.map((provider) => `<article class="admin-provider-row"><div><strong>${esc(provider.full_name)}</strong><small>${esc(provider.business_name || 'Independent provider')} · ${esc(provider.service_area)} · ${esc(provider.email)}</small></div><button class="tiny-button accept" data-approve="${provider.id}">Approve</button><button class="tiny-button reject" data-reject="${provider.id}">Decline</button></article>`).join('') : '<p class="api-empty">No provider applications are waiting for review.</p>';
    pendingList.onclick = async (event) => {
      const target = event.target.closest('[data-approve],[data-reject]');
      if (!target) return;
      const id = target.dataset.approve || target.dataset.reject;
      const provider = data.pending_providers.find((item) => String(item.id) === id);
      try {
        await request(`providers/${id}`, { method: 'PATCH', body: { full_name: provider?.full_name || '', phone: provider?.phone || '', verification_status: target.dataset.approve ? 'verified' : 'rejected', availability_status: provider?.availability_status || 'available', service_area: provider?.service_area || '' } });
        await loadAdminApprovals();
      } catch (error) { message(document.querySelector('.admin-approval-panel'), error.message, 'error'); }
    };
    await showNotifications();
  }

  async function loadAdminActivity() {
    if (!await requireRole('admin')) return;
    const data = (await request('dashboard')).data;
    const activity = document.querySelector('.activity-panel');
    if (!activity) return;
    activity.querySelectorAll('.activity-row,.api-empty').forEach((node) => node.remove());
    if (data.recent_activity.length) {
      data.recent_activity.forEach((item) => activity.insertAdjacentHTML('beforeend', `<article class="activity-row"><span class="activity-icon activity-green">•</span><div><strong>${esc(item.title)}</strong><small>${esc(item.detail)} · ${esc(formatDateTime(item.created_at))}</small></div></article>`));
    } else {
      activity.insertAdjacentHTML('beforeend', '<p class="api-empty">No recent activity yet.</p>');
    }
    await showNotifications();
  }

  async function loadReportForm() {
    const form = document.querySelector('.issue-form-panel form');
    if (!form) return;
    if (!token()) {
      window.location.href = `login.html?next=${encodeURIComponent(window.location.pathname + window.location.search)}`;
      return;
    }
    const titleLabel = document.createElement('label');
    titleLabel.className = 'showcase-label';
    titleLabel.innerHTML = 'Short title <span>*</span><input name="title" required maxlength="140" placeholder="For example: Streetlight out on Main Road">';
    form.insertBefore(titleLabel, form.querySelector('.showcase-label'));
    form.addEventListener('submit', async (event) => {
      event.preventDefault();
      const button = form.querySelector('button[type="submit"]');
      setBusy(button, true, 'Sending report…');
      try {
        const file = form.querySelector('input[type="file"]')?.files?.[0];
        const photo = file ? await upload(file, 'community_report') : null;
        const type = form.querySelector('input[name="type"]:checked')?.value || 'other';
        const categoryMap = { water: 'water_supply' };
        const result = await request('reports', { method: 'POST', body: { category: categoryMap[type] || type, title: titleLabel.querySelector('input').value, description: form.querySelector('textarea').value, location: form.querySelector('input[type="text"]').value, photo_upload_id: photo?.id } });
        window.location.href = `track-complaint.html?id=${result.data.id}`;
      } catch (error) { message(form, error.message, 'error'); setBusy(button, false); }
    });
  }

  async function loadComplaint() {
    const card = document.querySelector('.tracking-card');
    if (!card) return;
    if (!token()) {
      window.location.href = `login.html?next=${encodeURIComponent(window.location.pathname + window.location.search)}`;
      return;
    }
    const id = new URLSearchParams(window.location.search).get('id');
    let report;
    if (id) report = (await request(`reports/${encodeURIComponent(id)}`)).data;
    else {
      const reports = (await request('reports')).data;
      report = reports[0];
    }
    if (!report) { card.innerHTML = '<p class="api-empty">You have not submitted a community report yet.</p><a class="showcase-action showcase-primary" href="report-problem.html">Report a problem</a>'; return; }
    card.querySelector('.tracking-code').textContent = `REPORT · ${report.report_code}`;
    card.querySelector('.tracking-card-head h2').textContent = report.title;
    card.querySelector('.tracking-card-head p').textContent = `⌖ ${report.location}`;
    card.querySelector('.tracking-status').textContent = report.status.replaceAll('_', ' ');
    if (report.photo_path) card.querySelector('.tracking-photo').style.backgroundImage = `linear-gradient(180deg,transparent,rgba(20,45,28,.45)),url("${new URL(report.photo_path, window.location.href).href}")`;
    const states = [{ key: 'submitted', label: 'Report submitted', message: 'Your report was received by the community team.' }, { key: 'in_progress', label: 'Work is in progress', message: report.admin_update || 'The issue has been shared with the local team.' }, { key: 'resolved', label: 'Issue resolved', message: report.admin_update || 'The community team marked this issue as resolved.' }];
    const stateOrder = { submitted: 0, in_progress: 1, resolved: 2, closed: 2 };
    const current = stateOrder[report.status] ?? 0;
    card.querySelector('.tracking-timeline').innerHTML = states.map((state, index) => `<article class="timeline-item ${index <= current ? 'is-done' : ''}"><span class="timeline-mark">${index < current ? '✓' : index + 1}</span><div><strong>${state.label}</strong><p>${esc(state.message)}</p><small>${index === 0 ? esc(formatDateTime(report.created_at)) : index === current ? esc(formatDateTime(report.updated_at)) : 'Waiting for update'}</small></div></article>`).join('');
  }

  async function showNotifications() {
    const header = document.querySelector('.categories-header');
    if (!header || !token() || header.querySelector('.notification-summary')) return;
    try {
      const data = (await request('notifications')).data;
      const unread = data.filter((item) => !item.read_at);
      const panel = document.createElement('details');
      panel.className = 'notification-summary';
      panel.innerHTML = `<summary aria-label="Notifications" title="Notifications"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M18 9a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/></svg>${unread.length ? `<b>${unread.length}</b>` : ''}</summary><div class="notification-popover"><strong>Recent updates</strong>${data.length ? data.slice(0, 5).map((item) => `<article><b>${esc(item.title)}</b><span>${esc(item.message)}</span></article>`).join('') : '<p>No notifications yet.</p>'}<button type="button">Mark all read</button></div>`;
      panel.querySelector('button')?.addEventListener('click', async () => { await request('notifications/read-all', { method: 'PATCH' }); panel.remove(); showNotifications(); });
      const actions = header.querySelector('.categories-header-actions') || header;
      const signOutButton = actions.querySelector('.signout-button');
      if (signOutButton) actions.insertBefore(panel, signOutButton);
      else actions.append(panel);
    } catch { /* A notification panel is optional when the session is unavailable. */ }
  }

  async function loadLogin() {
    const status = document.querySelector('#google-signin-message');
    if (!status) return;
    loadGoogleSignIn();
    const query = new URLSearchParams(window.location.search);
    if (query.get('reason') === 'service-request') {
      message(status, 'Please sign in to send your service request. You will return to it after signing in.');
    }
  }

  async function loadStaffLogin() {
    const form = document.querySelector('#staff-login-form');
    if (!form) return;
    form.addEventListener('submit', async (event) => {
      event.preventDefault();
      const button = form.querySelector('button[type="submit"]');
      setBusy(button, true, 'Signing in...');
      try {
        const result = await request('auth/login', { method: 'POST', auth: false, body: { identifier: form.identifier.value, password: form.password.value } });
        if (!['admin', 'provider'].includes(result.data.user.role)) {
          await request('auth/logout', { method: 'POST', auth: false, headers: { Authorization: `Bearer ${result.data.token}` } });
          throw new Error('Customer accounts sign in with Google.');
        }
        sessionStorage.setItem(tokenKey, result.data.token);
        sessionStorage.setItem('assonora_user_role', result.data.user.role);
        if (result.data.user.role === 'customer') sessionStorage.setItem('assonora_customer_name', result.data.user.full_name || 'Customer');
        else sessionStorage.removeItem('assonora_customer_name');
        const role = result.data.user.role;
        const fallback = role === 'admin' ? 'admin-dashboard.html' : role === 'provider' ? 'provider-dashboard.html' : 'customer-dashboard.html';
        window.location.href = customerRedirect(fallback);
      } catch (error) {
        message(form, error.message, 'error');
        setBusy(button, false);
      }
    });
  }
  function customerRedirect(fallback = 'customer-dashboard.html') {
    const next = new URLSearchParams(window.location.search).get('next');
    if (next) {
      try {
        const destination = new URL(next, window.location.href);
        const pagesPath = new URL('.', window.location.href).pathname;
        if (destination.origin === window.location.origin && destination.pathname.startsWith(pagesPath)) {
          return destination.pathname + destination.search + destination.hash;
        }
      } catch { /* Use the customer dashboard when the requested destination is invalid. */ }
    }
    return fallback;
  }

  async function loadGoogleSignIn() {
    const button = document.querySelector('#customer-google-signin-button');
    const status = document.querySelector('#google-signin-message');
    if (!button) return;
    try {
      const config = (await request('auth/google-config', { auth: false })).data;
      if (!config.enabled || !config.client_id) {
        status.textContent = 'Google sign-in is not set up yet.';
        return;
      }
      await loadGoogleIdentityScript();
      const googleTokenClient = window.google.accounts.oauth2.initTokenClient({
        client_id: config.client_id,
        scope: 'openid email profile',
        prompt: 'select_account',
        callback: async (response) => {
          if (!response.access_token) {
            message(status, 'Google could not complete sign-in. Please try again.', 'error');
            resetGoogleSignInButton(button);
            return;
          }
          try {
            const result = (await request('auth/google', { method: 'POST', auth: false, body: { access_token: response.access_token } })).data;
            sessionStorage.setItem(tokenKey, result.token);
            sessionStorage.setItem('assonora_user_role', 'customer');
            sessionStorage.setItem('assonora_customer_name', result.user.full_name || 'Customer');
            if (result.needs_phone) await showGooglePhonePrompt();
            window.location.href = customerRedirect();
          } catch (error) {
            message(status, error.message, 'error');
            resetGoogleSignInButton(button);
          } finally {
            if (button.isConnected) resetGoogleSignInButton(button);
          }
        },
        error_callback: (error) => {
          const detail = error?.type === 'popup_failed_to_open'
            ? 'Your browser blocked the Google window. Allow pop-ups for this page, then try again.'
            : 'Google sign-in was closed before it finished. Please try again.';
          message(status, detail, 'error');
          resetGoogleSignInButton(button);
        },
      });
      button.disabled = false;
      button.addEventListener('click', () => {
        if (button.disabled) return;
        status.textContent = '';
        button.disabled = true;
        button.setAttribute('aria-busy', 'true');
        button.querySelector('.customer-google-button-label').textContent = 'Opening Google…';
        googleTokenClient.requestAccessToken({ prompt: 'select_account' });
      });
    } catch {
      status.textContent = 'Google sign-in could not load. Please try again in a moment.';
    }
  }

  function resetGoogleSignInButton(button) {
    button.disabled = false;
    button.removeAttribute('aria-busy');
    button.querySelector('.customer-google-button-label').textContent = 'Continue with Google';
  }

  function loadGoogleIdentityScript() {
    if (window.google?.accounts?.id) return Promise.resolve();
    return new Promise((resolve, reject) => {
      const existingScript = document.querySelector('script[data-google-identity]');
      if (existingScript) {
        existingScript.addEventListener('load', resolve, { once: true });
        existingScript.addEventListener('error', reject, { once: true });
        return;
      }
      const script = document.createElement('script');
      script.src = 'https://accounts.google.com/gsi/client';
      script.async = true;
      script.defer = true;
      script.dataset.googleIdentity = 'true';
      script.onload = resolve;
      script.onerror = reject;
      document.head.append(script);
    });
  }

  function showGooglePhonePrompt() {
    return new Promise((resolve) => {
      const dialog = document.createElement('dialog');
      dialog.className = 'google-phone-dialog';
      dialog.setAttribute('aria-labelledby', 'google-phone-title');
      dialog.innerHTML = '<form class="google-phone-card" id="google-phone-form"><p class="categories-eyebrow">One quick detail</p><h2 id="google-phone-title">Add your phone number</h2><p>We’ll use it for booking updates from your local service provider.</p><label class="showcase-label">Phone number <span>*</span><input name="phone" type="tel" required maxlength="30" autocomplete="tel" placeholder="+91 98765 43210"></label><p class="google-phone-error" role="alert"></p><button class="showcase-submit" type="submit">Continue <span aria-hidden="true">→</span></button></form>';
      document.body.append(dialog);
      const form = dialog.querySelector('#google-phone-form');
      form.addEventListener('submit', async (event) => {
        event.preventDefault();
        const button = form.querySelector('button[type="submit"]');
        setBusy(button, true, 'Saving…');
        try {
          await request('auth/complete-profile', { method: 'POST', body: { phone: form.phone.value } });
          dialog.close();
          dialog.remove();
          resolve();
        } catch (error) {
          form.querySelector('.google-phone-error').textContent = error.message;
          setBusy(button, false);
        }
      });
      dialog.addEventListener('cancel', (event) => event.preventDefault());
      dialog.showModal();
      form.phone.focus();
    });
  }

  async function loadProviderCreate() {
    const form = document.querySelector('#provider-create-form');
    if (!form || !await requireRole('admin')) return;
    const categorySelect = form.elements.provider_category_id;
    const categories = (await request('categories', { auth: false })).data;
    categorySelect.innerHTML = `<option value="">Choose a category</option>${categories.map((category) => `<option value="${category.id}">${esc(category.name)}</option>`).join('')}`;
    form.addEventListener('submit', async (event) => {
      event.preventDefault();
      const button = form.querySelector('button[type="submit"]');
      if (!categorySelect.value) {
        message(form, 'Choose the provider category before creating the account.', 'error');
        categorySelect.focus();
        return;
      }
      setBusy(button, true, 'Creating provider account...');
      try {
        const result = await request('providers', { method: 'POST', body: {
          full_name: form.elements.full_name.value,
          email: form.elements.email.value,
          phone: form.elements.phone.value,
          service_area: form.elements.service_area.value,
          address: form.elements.address.value,
          experience_years: Number(form.elements.experience_years.value || 0),
          bio: form.elements.bio.value,
          password: form.elements.password.value,
          provider_category_id: Number(categorySelect.value),
        } });
        form.reset();
        message(form, `Provider account created successfully (account ${result.data.id}). Their profile is awaiting admin review.`);
      } catch (error) {
        message(form, error.message, 'error');
      } finally {
        setBusy(button, false);
      }
    });
  }
  async function loadCustomerDashboard() {
    if (!await requireRole('customer')) return;
    const [dashboardResult, bookingsResult] = await Promise.all([
      request('dashboard'),
      request('bookings', { query: { per_page: 200 } }),
    ]);
    const data = dashboardResult.data;
    const bookings = bookingsResult.data || [];
    const cards = document.querySelectorAll('.metric-card>strong');
    [data.summary.total_bookings, data.summary.active_bookings, data.summary.completed_bookings].forEach((value, index) => { if (cards[index]) cards[index].textContent = value ?? 0; });
    const list = document.querySelector('.customer-bookings');
    if (!list) return;
    const count = document.querySelector('.customer-bookings-count');
    const filter = document.querySelector('#customer-booking-filter');
    const allowedStatuses = new Set(['all', 'active', 'requested', 'accepted', 'on_the_way', 'in_progress', 'completed', 'declined', 'cancelled']);
    const query = new URLSearchParams(window.location.search);
    const initialStatus = allowedStatuses.has(query.get('booking_status')) ? query.get('booking_status') : 'all';
    if (filter) filter.value = initialStatus;
    const activeStatuses = new Set(['requested', 'accepted', 'on_the_way', 'in_progress']);
    const renderBookings = () => {
      const selected = filter?.value || 'all';
      const visible = bookings.filter((booking) => selected === 'all'
        || (selected === 'active' ? activeStatuses.has(booking.status) : booking.status === selected));
      if (count) count.textContent = selected === 'all' ? `${bookings.length} booking${bookings.length === 1 ? '' : 's'}` : `${visible.length} ${selected === 'active' ? 'active ' : ''}booking${visible.length === 1 ? '' : 's'}`;
      list.innerHTML = visible.length ? visible.map((booking) => `<article class="customer-booking-row">
        <div class="customer-booking-main"><p class="categories-eyebrow">${esc(booking.booking_code)}</p><h3>${esc(booking.service_name)}</h3><p class="customer-booking-provider">${esc(booking.provider_name)}</p><p class="customer-booking-meta">${esc(formatDateTime(booking.preferred_at))}</p></div>
        <div class="customer-booking-cost"><span>Service total</span><strong>${esc(bookingTotalLabel(booking))}</strong></div>
        <div class="customer-booking-actions"><span class="admin-status-pill status-${esc(booking.status)}">${esc(booking.status.replaceAll('_', ' '))}</span><a class="showcase-action" href="customer-booking-view.html?id=${encodeURIComponent(booking.id)}">View details</a>${booking.status === 'completed' ? `<button class="tiny-button accept" data-review="${booking.id}">Leave a review</button>` : ''}</div>
      </article>`).join('') : '<p class="api-empty">No bookings match this filter. Try another status or browse services to book one.</p>';
    };
    renderBookings();
    filter?.addEventListener('change', () => {
      const nextQuery = new URLSearchParams(window.location.search);
      if (filter.value === 'all') nextQuery.delete('booking_status');
      else nextQuery.set('booking_status', filter.value);
      const queryString = nextQuery.toString();
      window.history.replaceState(null, '', `${window.location.pathname}${queryString ? `?${queryString}` : ''}`);
      document.querySelectorAll('[data-booking-filter-link]').forEach((link) => {
        link.classList.toggle('is-selected', link.dataset.bookingFilterLink === filter.value);
      });
      renderBookings();
    });
    document.querySelectorAll('[data-booking-filter-link]').forEach((link) => {
      link.classList.toggle('is-selected', link.dataset.bookingFilterLink === initialStatus);
      link.addEventListener('click', (event) => {
        event.preventDefault();
        if (filter) {
          filter.value = link.dataset.bookingFilterLink;
          filter.dispatchEvent(new Event('change'));
        }
      });
    });
    list.onclick = async (event) => {
      const button = event.target.closest('[data-review]');
      if (!button) return;
      const row = button.closest('.customer-booking-row');
      if (!row) return;
      if (row.querySelector('form')) return;
      row.insertAdjacentHTML('beforeend', `<form class="inline-review-form"><label>Rating <select name="rating"><option value="5">5 stars</option><option value="4">4 stars</option><option value="3">3 stars</option><option value="2">2 stars</option><option value="1">1 star</option></select></label><input name="review_text" maxlength="1000" placeholder="Share a short review"><button class="tiny-button accept">Submit</button></form>`);
      row.querySelector('.inline-review-form').addEventListener('submit', async (submitEvent) => {
        submitEvent.preventDefault();
        const form = submitEvent.currentTarget;
        try { await request('reviews', { method: 'POST', body: { booking_id: Number(button.dataset.review), rating: Number(form.rating.value), review_text: form.review_text.value } }); form.replaceWith(document.createTextNode('Thank you for your review.')); }
        catch (error) { message(row, error.message, 'error'); }
      });
    };
    await showNotifications();
  }

  async function loadCustomerBookingView() {
    if (!await requireRole('customer')) return;
    const host = document.querySelector('.customer-booking-detail');
    const id = new URLSearchParams(window.location.search).get('id');
    if (!host || !id || !/^\d+$/.test(id)) throw new Error('This booking could not be found.');
    const booking = (await request(`bookings/${encodeURIComponent(id)}`)).data;
    const statusSteps = [
      ['requested', 'Request sent'],
      ['accepted', 'Provider approved'],
      ['on_the_way', 'Provider on the way'],
      ['in_progress', 'Work in progress'],
      ['completed', 'Completed'],
    ];
    const statusIndex = statusSteps.findIndex(([status]) => status === booking.status);
    const finalStatuses = new Set(['declined', 'cancelled']);
    const statusLabel = (booking.status || 'requested').replaceAll('_', ' ');
    const detail = (label, value) => `<div><dt>${esc(label)}</dt><dd>${esc(value || 'Not provided')}</dd></div>`;
    const currentTotal = bookingTotalLabel(booking);
    const attachment = booking.customer_photo_path
      ? `<div><dt>Attached photo</dt><dd><a href="${esc(booking.customer_photo_path)}" data-customer-booking-photo>View attached photo</a></dd></div>`
      : detail('Attached photo', 'None');
    host.innerHTML = `<header class="customer-booking-detail-heading"><div><p class="categories-eyebrow">BOOKING ${esc(booking.booking_code)}</p><h1>${esc(booking.service_name)}</h1><p>Provider: <strong>${esc(booking.provider_name)}</strong></p></div><span class="admin-status-pill status-${esc(booking.status)}">${esc(statusLabel)}</span></header>
      <section class="customer-booking-total"><div><p class="categories-eyebrow">SERVICE TOTAL</p><strong>${esc(currentTotal)}</strong><span>Current amount for this booking</span></div></section>
      ${finalStatuses.has(booking.status) ? `<section class="customer-booking-status-final"><strong>This booking was ${esc(statusLabel)}.</strong></section>` : `<section class="customer-booking-progress"><p class="categories-eyebrow">BOOKING PROGRESS</p><ol>${statusSteps.map(([status, label], index) => `<li class="${index <= statusIndex ? 'is-complete' : ''} ${status === booking.status ? 'is-current' : ''}"><span>${index < statusIndex ? '✓' : index + 1}</span><strong>${label}</strong></li>`).join('')}</ol></section>`}
      <div class="customer-booking-detail-grid"><section class="customer-booking-detail-card"><p class="categories-eyebrow">SERVICE INFORMATION</p><h2>What you requested</h2><ul class="booking-service-line-list">${bookingServiceLines(booking)}</ul><dl>${detail('Your notes', booking.problem_description)}${detail('Service address', booking.service_address)}${detail('Appointment', formatDateTime(booking.preferred_at))}${detail('Requested on', formatDateTime(booking.created_at))}${attachment}</dl></section><section class="customer-booking-detail-card"><p class="categories-eyebrow">PROVIDER</p><h2>${esc(booking.provider_name)}</h2><dl>${detail('Phone number', booking.provider_phone)}${detail('Provider update', booking.provider_note)}</dl></section></div>
      <footer class="customer-booking-detail-actions"><a class="showcase-action" href="customer-dashboard.html">Back to my bookings</a>${['requested', 'accepted'].includes(booking.status) ? `<button class="customer-cancel-booking" type="button" data-cancel-booking="${esc(id)}">Cancel booking</button>` : ''}</footer>`;
    host.onclick = async (event) => {
      const photoLink = event.target.closest('[data-customer-booking-photo]');
      if (photoLink) {
        event.preventDefault();
        const previewWindow = window.open('', '_blank');
        try {
          const response = await fetch(photoLink.href, { headers: { Authorization: `Bearer ${token()}` } });
          if (!response.ok) throw new Error('The attached photo could not be opened.');
          const previewUrl = URL.createObjectURL(await response.blob());
          if (previewWindow) previewWindow.location.href = previewUrl;
          else window.location.href = previewUrl;
        } catch (error) {
          previewWindow?.close();
          message(host, error.message, 'error');
        }
        return;
      }
      const button = event.target.closest('[data-cancel-booking]');
      if (!button || !window.confirm('Cancel this booking?')) return;
      button.disabled = true;
      try {
        await request(`bookings/${encodeURIComponent(id)}`, { method: 'PATCH', body: { status: 'cancelled' } });
        await loadCustomerBookingView();
      } catch (error) {
        message(host, error.message, 'error');
        button.disabled = false;
      }
    };
    await showNotifications();
  }

  async function loadCustomerActivity() {
    if (!await requireRole('customer')) return;
    const list = document.querySelector('.customer-activity-list');
    if (!list) return;
    try {
      const notifications = (await request('notifications')).data;
      list.innerHTML = notifications.length ? notifications.map((item) => {
        const date = parseApiDate(item.created_at);
        return `<article class="activity-row customer-activity-row"><span class="activity-icon activity-green" aria-hidden="true">${item.read_at ? '•' : '●'}</span><div><strong>${esc(item.title)}</strong><small>${esc(item.message)}</small><time datetime="${date ? date.toISOString() : ''}">${esc(formatDateTime(item.created_at))}</time></div>${item.read_at ? '' : '<span class="customer-activity-new">New</span>'}</article>`;
      }).join('') : '<p class="api-empty">There is no recent activity yet. Your booking updates will appear here.</p>';
    } catch (error) {
      list.innerHTML = '';
      message(list, error.message || 'We could not load your recent activity.', 'error');
    }
  }
  async function syncCustomerHeader() {
    const customerPages = new Set(['homepage.html', 'categories.html', 'providers.html', 'provider-profile.html', 'services.html', 'book-service.html', 'customer-dashboard.html', 'customer-booking-view.html', 'customer-activity.html', 'login.html', 'report-problem.html', 'track-complaint.html', 'mobile-view.html']);
    const currentPage = window.location.pathname.split('/').pop();
    const header = document.querySelector('.categories-header');
    if (!header || !customerPages.has(currentPage)) return;
    const privateLinks = header.querySelectorAll('[data-customer-link="bookings"], [data-customer-link="activity"]');
    privateLinks.forEach((link) => { link.hidden = true; });
    if (!token()) return;

    let customerName = sessionStorage.getItem('assonora_customer_name');
    if (!customerName) {
      try {
        const account = (await request('auth/me')).data.user;
        if (account.role !== 'customer') return;
        customerName = account.full_name || 'Customer';
        sessionStorage.setItem('assonora_customer_name', customerName);
      } catch {
        return;
      }
    }

    const actions = header.querySelector('.categories-header-actions');
    if (!actions) return;
    privateLinks.forEach((link) => { link.hidden = false; });
    actions.querySelector('.categories-login:not(.signout-button)')?.remove();
    let name = actions.querySelector('.customer-header-name');
    if (!name) {
      name = document.createElement('span');
      name.className = 'customer-header-name';
      actions.append(name);
    }
    name.title = customerName;
    name.textContent = customerName;
    let signOut = actions.querySelector('.signout-button');
    if (!signOut) {
      signOut = document.createElement('button');
      signOut.className = 'categories-login signout-button';
      signOut.type = 'button';
      signOut.textContent = 'Sign out';
      actions.append(signOut);
    }
    actions.insertBefore(name, signOut);
    setUpSignOut();
  }  function setUpSignOut() {
    document.querySelectorAll('.signout-button').forEach((button) => {
      if (button.dataset.signoutBound === 'true') return;
      button.dataset.signoutBound = 'true';
      button.addEventListener('click', async () => {
        try {
          if (token()) await request('auth/logout', { method: 'POST' });
        } catch {
          // Clear the local session even if the API is unreachable.
        }
        sessionStorage.removeItem(tokenKey);
        sessionStorage.removeItem('assonora_customer_name');
        sessionStorage.removeItem('assonora_user_role');
        window.location.href = 'homepage.html';
      });
    });
  }
  async function loadProviderProfileEditor() {
    const form = document.querySelector('#provider-profile-form');
    if (!form || !await requireRole('provider')) return;
    const data = (await request('providers/me')).data;
    for (const field of ['full_name', 'phone', 'business_name', 'bio', 'service_area', 'address']) if (form.elements[field]) form.elements[field].value = data[field] || '';
    if (form.elements.availability_status) form.elements.availability_status.value = data.availability_status;
    form.addEventListener('submit', async (event) => {
      event.preventDefault();
      const button = form.querySelector('button[type="submit"]');
      setBusy(button, true, 'Saving profile…');
      try {
        const photo = form.photo.files[0] ? await upload(form.photo.files[0], 'provider_profile') : null;
        await request('providers/me', { method: 'PATCH', body: { full_name: form.full_name.value, phone: form.phone.value, business_name: form.business_name.value, bio: form.bio.value, service_area: form.service_area.value, address: form.address.value, availability_status: form.availability_status.value, profile_image_upload_id: photo?.id } });
        message(form, 'Your provider profile was saved.');
      } catch (error) { message(form, error.message, 'error'); }
      finally { setBusy(button, false); }
    });
  }

  function setupPasswordChangeForm() {
    const passwordForm = document.querySelector('#password-change-form');
    passwordForm?.addEventListener('submit', async (event) => {
      event.preventDefault();
      const button = passwordForm.querySelector('button[type="submit"]');
      if (passwordForm.new_password.value.length < 12) {
        message(passwordForm, 'Choose a password with at least 12 characters.', 'error');
        return;
      }
      setBusy(button, true, 'Updating password…');
      try {
        await request('auth/change-password', { method: 'POST', body: { current_password: passwordForm.current_password.value, new_password: passwordForm.new_password.value } });
        passwordForm.reset();
        message(passwordForm, 'Your password was changed. Other signed-in sessions have been ended.');
      } catch (error) { message(passwordForm, error.message, 'error'); }
      finally { setBusy(button, false); }
    });
  }

  async function loadProviderAccountSecurity() {
    if (!await requireRole('provider')) return;
    setupPasswordChangeForm();
    await showNotifications();
  }

  async function loadAdminProviders() {
    if (!await requireRole('admin')) return;
    const result = await request('providers', { query: { status: 'all', sort: 'name' } });
    const list = document.querySelector('.admin-providers-list');
    const count = document.querySelector('.admin-providers-panel .admin-record-count');
    const search = document.querySelector('.admin-provider-search input');
    if (!list) return;
    if (count) count.textContent = `${result.data.length} provider${result.data.length === 1 ? '' : 's'}`;
    const renderProviders = (query = '') => {
      const term = query.trim().toLowerCase();
      const providers = result.data.filter((provider) => [provider.full_name, provider.business_name, provider.categories, provider.service_area, provider.verification_status].some((value) => String(value || '').toLowerCase().includes(term)));
      list.innerHTML = providers.length ? providers.map((provider) => `<tr><td><strong>${esc(provider.full_name)}</strong><small>${esc(provider.phone || 'No phone listed')}</small></td><td>${esc(provider.business_name || '—')}</td><td>${esc(provider.categories || 'No services added')}</td><td>${esc(provider.service_area || '—')}</td><td>${esc(provider.experience_years)} years</td><td>★ ${esc(provider.rating)} <small>(${esc(provider.review_count)})</small></td><td><span class="admin-status-pill status-${esc(provider.verification_status)}">${esc(provider.verification_status)}</span></td></tr>`).join('') : '<tr><td colspan="7">No providers match this search.</td></tr>';
    };
    renderProviders();
    search?.addEventListener('input', () => renderProviders(search.value));
  }

  async function loadAdminBookings() {
    if (!await requireRole('admin')) return;
    const result = await request('bookings');
    const list = document.querySelector('.admin-bookings-list');
    const count = document.querySelector('.admin-bookings-panel .admin-record-count');
    if (!list) return;
    if (count) count.textContent = `${result.data.length} booking${result.data.length === 1 ? '' : 's'}`;
    const statuses = ['requested', 'accepted', 'declined', 'on_the_way', 'in_progress', 'completed', 'cancelled'];
    list.innerHTML = result.data.length ? result.data.map((booking) => `<tr data-admin-booking="${booking.id}"><td><strong>${esc(booking.booking_code)}</strong><small>${esc(formatDateTime(booking.created_at))}</small></td><td>${esc(booking.customer_name)}</td><td>${esc(booking.provider_name)}</td><td>${esc(booking.service_name)}</td><td>${esc(formatDateTime(booking.preferred_at))}</td><td>${esc(bookingTotalLabel(booking))}</td><td><span class="admin-status-pill status-${esc(booking.status)}">${esc(booking.status.replaceAll('_', ' '))}</span></td><td><div class="admin-booking-update"><select aria-label="Update booking status">${statuses.map((status) => `<option value="${status}" ${status === booking.status ? 'selected' : ''}>${status.replaceAll('_', ' ')}</option>`).join('')}</select><button class="tiny-button accept" type="button" data-save-booking="${booking.id}">Save</button></div></td></tr>`).join('') : '<tr><td colspan="8">No bookings have been submitted yet.</td></tr>';
    list.onclick = async (event) => {
      const button = event.target.closest('[data-save-booking]');
      if (!button) return;
      const row = button.closest('[data-admin-booking]');
      button.disabled = true;
      try {
        await request(`bookings/${button.dataset.saveBooking}`, { method: 'PATCH', body: { status: row.querySelector('select').value } });
        await loadAdminBookings();
      } catch (error) {
        message(document.querySelector('.admin-bookings-panel'), error.message, 'error');
        button.disabled = false;
      }
    };
  }

  async function loadAdminCatalog() {
    if (!await requireRole('admin')) return;
    const [categoryResult, serviceResult] = await Promise.all([request('categories', { query: { include_inactive: 1 } }), request('services', { query: { include_inactive: 1 } })]);
    const categories = categoryResult.data;
    const services = serviceResult.data;
    const categoryList = document.querySelector('.category-admin-list');
    const serviceList = document.querySelector('.service-admin-list');
    const categorySelect = document.querySelector('#service-create-form select[name="category_id"]');
    categorySelect.innerHTML = categories.map((category) => `<option value="${category.id}">${esc(category.name)}</option>`).join('');
    categoryList.innerHTML = categories.map((category) => `<article class="catalog-admin-row"><span>${esc(category.icon || '✦')}</span><div><strong>${esc(category.name)}</strong><small>${esc(category.description || '')}</small></div></article>`).join('');
    serviceList.innerHTML = services.length ? services.map((service) => `<article class="catalog-admin-row"><span>•</span><div><strong>${esc(service.name)}</strong><small>${esc(service.category_name)}</small></div></article>`).join('') : '<p class="api-empty">No individual services have been added yet.</p>';
    const categoryForm = document.querySelector('#category-create-form');
    categoryForm.addEventListener('submit', async (event) => {
      event.preventDefault();
      const button = categoryForm.querySelector('button[type="submit"]');
      setBusy(button, true, 'Adding…');
      try { await request('categories', { method: 'POST', body: { name: categoryForm.name.value, description: categoryForm.description.value, icon: categoryForm.icon.value } }); window.location.reload(); }
      catch (error) { message(categoryForm, error.message, 'error'); }
      finally { setBusy(button, false); }
    });
    const serviceForm = document.querySelector('#service-create-form');
    serviceForm.addEventListener('submit', async (event) => {
      event.preventDefault();
      const button = serviceForm.querySelector('button[type="submit"]');
      setBusy(button, true, 'Adding…');
      try { await request('services', { method: 'POST', body: { category_id: Number(serviceForm.category_id.value), name: serviceForm.name.value, description: serviceForm.description.value } }); window.location.reload(); }
      catch (error) { message(serviceForm, error.message, 'error'); }
      finally { setBusy(button, false); }
    });
  }

  async function loadAdminReports() {
    if (!await requireRole('admin')) return;
    const list = document.querySelector('.admin-reports-list');
    if (!list) return;
    const reports = (await request('reports')).data;
    list.innerHTML = reports.length ? reports.map((report) => `<article class="report-admin-row" data-report="${report.id}"><div class="report-admin-summary"><div><span class="tracking-code">${esc(report.report_code)} · ${esc(report.category.replaceAll('_', ' '))}</span><h3>${esc(report.title)}</h3><p>${esc(report.description)}</p><small>${esc(report.location)} · Reported by ${esc(report.reporter_name)} · ${esc(formatDateTime(report.created_at))}</small>${report.photo_path ? `<a href="${esc(new URL(report.photo_path, window.location.href).href)}" target="_blank" rel="noopener">View attachment</a>` : ''}</div><span class="tracking-status">${esc(report.status.replaceAll('_', ' '))}</span></div><label class="showcase-label">Progress update<textarea name="admin_update" rows="2" maxlength="500">${esc(report.admin_update || '')}</textarea></label><div class="report-admin-actions"><select name="status"><option value="submitted" ${report.status === 'submitted' ? 'selected' : ''}>Submitted</option><option value="in_progress" ${report.status === 'in_progress' ? 'selected' : ''}>In progress</option><option value="resolved" ${report.status === 'resolved' ? 'selected' : ''}>Resolved</option><option value="closed" ${report.status === 'closed' ? 'selected' : ''}>Closed</option></select><button class="tiny-button accept" type="button" data-save-report="${report.id}">Save update</button></div></article>`).join('') : '<p class="api-empty">No community reports have been submitted.</p>';
    list.onclick = async (event) => {
      const button = event.target.closest('[data-save-report]');
      if (!button) return;
      const row = button.closest('.report-admin-row');
      button.disabled = true;
      try {
        await request(`reports/${button.dataset.saveReport}`, { method: 'PATCH', body: { status: row.querySelector('[name="status"]').value, admin_update: row.querySelector('[name="admin_update"]').value } });
        message(row, 'Report update saved and the reporter was notified.');
      } catch (error) { message(row, error.message, 'error'); }
      finally { button.disabled = false; }
    };
  }

  const page = window.location.pathname.split('/').pop();
  setUpSignOut();
  syncCustomerHeader();
  const actions = {
    'homepage.html': loadHome,
    'categories.html': loadCategories,
    'providers.html': loadProviders,
    'services.html': loadServicesDirectory,
    'provider-profile.html': loadProfile,
    'book-service.html': loadBooking,
    'provider-dashboard.html': loadProviderDashboard,
    'provider-requests.html': loadProviderRequests,
    'provider-request-view.html': loadProviderRequestView,
    'provider-services.html': loadProviderServices,
    'admin-dashboard.html': loadAdminDashboard,
    'admin-approvals.html': loadAdminApprovals,
    'admin-activity.html': loadAdminActivity,
    'admin-bookings.html': loadAdminBookings,
    'admin-providers.html': loadAdminProviders,
    'report-problem.html': loadReportForm,
    'track-complaint.html': loadComplaint,
    'login.html': loadLogin,
    'staff-login.html': loadStaffLogin,
    'provider-create.html': loadProviderCreate,
    'customer-dashboard.html': loadCustomerDashboard,
    'customer-booking-view.html': loadCustomerBookingView,
    'customer-activity.html': loadCustomerActivity,
    'provider-settings.html': loadProviderProfileEditor,
    'provider-account-security.html': loadProviderAccountSecurity,
    'admin-catalog.html': loadAdminCatalog,
    'admin-reports.html': loadAdminReports,
    'mobile-view.html': loadMobileView,
  };
  actions[page]?.().catch((error) => {
    const target = document.querySelector('main') || document.body;
    message(target, error.message, 'error');
  });
})();
