/**
 * Quick View Module — Shared functionality for product quick view across all theme modules
 * Used by: Featured products, Best Sellers, Category products, etc.
 */

(function() {
  'use strict';

  function dcLangText(key, fallback) {
    const value = window.dcLang && window.dcLang[key];

    return value ? String(value) : fallback;
  }

  function clearCfpWriteMenu(callBtn) {
    if (!callBtn) return;

    callBtn.removeAttribute('data-dc-cfp-write-toggle');
    callBtn.removeAttribute('aria-haspopup');
    callBtn.removeAttribute('aria-expanded');

    const menu = callBtn.parentElement
      ? callBtn.parentElement.querySelector('[data-dc-cfp-write-menu]')
      : null;

    if (menu) menu.remove();
  }

  function buildCfpWriteMenu(channels) {
    const menu = document.createElement('div');
    menu.className = 'hidden absolute right-0 top-full z-30 mt-2 w-56 rounded-2xl border border-gray-100 bg-white py-1.5 shadow-xl';
    menu.setAttribute('data-dc-cfp-write-menu', '');
    menu.setAttribute('role', 'menu');

    const hint = document.createElement('p');
    hint.className = 'px-3 py-2 text-[11px] font-bold uppercase tracking-widest text-gray-400';
    hint.textContent = dcLangText('text_cfp_write_hint', 'Choose where to message us');
    menu.appendChild(hint);

    channels.forEach(function(channel) {
      const isEmail = channel.type === 'email';
      const link = document.createElement('a');
      link.className = 'flex items-center gap-2 px-3 py-2.5 text-sm text-gray-700 transition hover:bg-gray-50';
      link.setAttribute('role', 'menuitem');
      link.setAttribute('href', String(channel.href || ''));

      if (!isEmail) {
        link.setAttribute('target', '_blank');
        link.setAttribute('rel', 'noopener nofollow');
      }

      const icon = document.createElement('i');
      icon.setAttribute('data-lucide', isEmail ? 'mail' : 'message-circle');
      icon.className = 'w-4 h-4 text-blue-600 flex-shrink-0';

      const label = document.createElement('span');
      label.className = 'truncate';
      label.textContent = channel.name || dcLangText(
        isEmail ? 'text_cfp_write_email' : 'text_cfp_write_messenger',
        isEmail ? 'E-mail' : 'Messenger'
      );

      link.appendChild(icon);
      link.appendChild(label);
      menu.appendChild(link);
    });

    return menu;
  }

  const QuickView = {
    /**
     * Initialize Quick View for a specific product grid
     * @param {Object} options Configuration options
     *   - modalId: ID of the modal element (default: 'qv-modal')
     *   - panelId: ID of the panel element (default: 'qv-panel')
     *   - prefix: Prefix for element IDs (default: empty string)
     *   - cardSelector: Selector for product cards (default: '.product-card')
     */
    init: function(options = {}) {
      this.options = {
        modalId: options.modalId || 'qv-modal',
        panelId: options.panelId || 'qv-panel',
        prefix: options.prefix ? options.prefix + '-' : '',
        cardSelector: options.cardSelector || '.product-card'
      };
    },

    /**
     * Open quick view modal for a product
     * @param {string|number} productId Product ID
     */
    open: function(productId) {
      const card = document.querySelector(`${this.options.cardSelector}[data-id="${productId}"]`);
      if (!card) return;

      const modal = this._getModal();
      const panel = this._getPanel();

      // Populate data from card
      this._populateFromCard(productId, card);

      // Show modal with animation
      modal.classList.remove('opacity-0', 'pointer-events-none');
      
      setTimeout(() => {
        panel.classList.remove('translate-y-6', 'opacity-0');
      }, 10);

      // Lucide icons
      if (window.lucide) {
        lucide.createIcons();
      }
    },

    /**
     * Close quick view modal
     */
    close: function() {
      const modal = this._getModal();
      const panel = this._getPanel();

      if (!modal || !panel) return;

      panel.classList.add('translate-y-6', 'opacity-0');
      
      setTimeout(() => {
        modal.classList.add('opacity-0', 'pointer-events-none');
      }, 280);
    },

    /**
     * Extract data from product card DOM and populate modal
     * @private
     */
    _populateFromCard: function(productId, card) {
      const imgEl = card.querySelector('img');
      const nameEl = card.querySelector('h3');
      const priceEl = card.querySelector('[class*="text-base"], [class*="text-lg"]');
      const oldPriceCardEl = card.querySelector('.line-through');
      const discountEl = card.querySelector('[class*="bg-red"]');
      
      const image = imgEl ? imgEl.src : '';
      const name = nameEl ? nameEl.innerText.trim() : '';
      const price = priceEl ? priceEl.innerText.trim() : '';
      const oldPrice = oldPriceCardEl ? oldPriceCardEl.innerText.trim() : '';
      const discountPct = discountEl ? discountEl.innerText.trim() : '';
      const rating = parseFloat(card.dataset.rating || '0');
      const description = card.dataset.description || '';
      const brand = card.dataset.brand || card.dataset.manufacturer || '';
      const model = card.dataset.model || '';
      const stock = (card.dataset.stock || '').trim();
      const minimum = parseFloat(card.dataset.minimum || '1') || 1;
      const isInStock = (String(card.dataset.isInStock || '').toLowerCase() === '1' || String(card.dataset.isInStock || '').toLowerCase() === 'true');
      const inWishlist = card.dataset.inWishlist === '1';

      // Set image
      const imgModal = document.getElementById('qv-img');
      if (imgModal) imgModal.src = image;

      // Set basic info
      this._setElementContent('qv-category', brand);
      // Use localized prefix if available
      const modelPrefix = (window.dcLang && window.dcLang.text_model_prefix) ? window.dcLang.text_model_prefix : 'Product Code: ';
      this._setElementContent('qv-model', model ? (modelPrefix + model) : '');
      this._setElementContent('qv-name', name);
      this._setElementContent('qv-price', price);
      
      // Set description
      const descEl = document.getElementById('qv-description');
      if (descEl) {
        descEl.textContent = description;
      }

      // Set stock status
      const stockWrapEl = document.getElementById('qv-stock-wrap');
      const stockTextEl = document.getElementById('qv-stock');
      const stockIconEl = document.getElementById('qv-stock-icon');

      if (stockWrapEl && stockTextEl) {
        if (stock) {
          stockTextEl.textContent = stock;
          stockWrapEl.classList.remove('hidden', 'text-emerald-600', 'text-red-500');
          stockWrapEl.classList.add(isInStock ? 'text-emerald-600' : 'text-red-500');

          if (stockIconEl) {
            stockIconEl.classList.toggle('hidden', !isInStock);
          }
        } else {
          stockWrapEl.classList.add('hidden');
        }
      }

      // Set localized features (dynamic list)
      const featuresList = document.getElementById('qv-features');
      if (featuresList) {
        const fallbackFeatures = [
          { icon: 'truck', title: '', text: (window.dcLang && window.dcLang.text_qv_feature_delivery) ? window.dcLang.text_qv_feature_delivery : 'Free shipping on this item', sort_order: 0 },
          { icon: 'shield-check', title: '', text: (window.dcLang && window.dcLang.text_qv_feature_warranty) ? window.dcLang.text_qv_feature_warranty : '2-year manufacturer warranty', sort_order: 1 },
          { icon: 'refresh-ccw', title: '', text: (window.dcLang && window.dcLang.text_qv_feature_returns) ? window.dcLang.text_qv_feature_returns : '30-day hassle-free returns', sort_order: 2 }
        ];

        const configured = (window.dcLang && Array.isArray(window.dcLang.quickview_features)) ? window.dcLang.quickview_features : fallbackFeatures;
        featuresList.innerHTML = this._renderFeatures(configured);
      }

      // Set "View full product" link
      const viewFullEl = document.getElementById('qv-view-full');
      if (viewFullEl) {
        const href = card.dataset.href || '#';
        viewFullEl.href = href;
        const viewFullText = document.getElementById('qv-view-full-text');
        if (viewFullText) {
          viewFullText.textContent = (window.dcLang && window.dcLang.text_view_full_product) ? window.dcLang.text_view_full_product : 'View Full Product';
        }
      }

      // Wire wishlist button (removed entirely when the wishlist store
      // toggle is off — `window.dcWishlistEnabled` comes from the header).
      const wishBtn = document.getElementById('qv-wishlist-btn');
      if (wishBtn && window.dcWishlistEnabled === false) {
        wishBtn.remove();
      } else if (wishBtn) {
        wishBtn.dataset.inWishlist = inWishlist ? '1' : '0';
        this._applyWishlistState(wishBtn, inWishlist);
        wishBtn.onclick = (e) => {
          e.stopPropagation();
          dcAddToWishlist(productId, wishBtn);
        };
      }

      // Set rating
      const starsHtml = this._renderStars(rating);
      const starsEl = document.getElementById('qv-stars');
      if (starsEl) starsEl.innerHTML = starsHtml;
      
      const ratingEl = document.getElementById('qv-rating');
      if (ratingEl) {
        if (rating > 0) {
          ratingEl.textContent = rating.toFixed(1);
          ratingEl.style.display = '';
        } else {
          ratingEl.textContent = '';
          ratingEl.style.display = 'none';
        }
      }

      // Set old price and discount if available
      const oldPriceEl = document.getElementById('qv-old-price');
      const badgeEl = document.getElementById('qv-badge');
      
      if (oldPrice && price) {
        if (oldPriceEl) oldPriceEl.textContent = oldPrice;
        this._setElementContent('qv-price', price);
        if (badgeEl && discountPct) {
          badgeEl.textContent = discountPct;
          badgeEl.style.display = '';
        }
        if (oldPriceEl) oldPriceEl.style.display = '';
      } else {
        if (oldPriceEl) oldPriceEl.style.display = 'none';
        if (badgeEl) badgeEl.style.display = 'none';
      }

      // Set "You Save" monetary savings
      const savingsEl = document.getElementById('qv-savings');
      if (savingsEl) {
        if (oldPrice && price) {
          var oldPriceNum = this._parsePriceValue(oldPrice);
          var priceNum = this._parsePriceValue(price);
          var saved = oldPriceNum - priceNum;
          if (saved > 0) {
            var symbol = (oldPrice || '').replace(/[\d.,\s]/g, '') || '';
            var youSaveText = (window.dcLang && window.dcLang.text_you_save) ? window.dcLang.text_you_save : 'You Save';
            savingsEl.textContent = youSaveText + ': ' + symbol + '' + saved.toFixed(2);
            savingsEl.style.display = '';
          } else {
            savingsEl.style.display = 'none';
          }
        } else {
          savingsEl.style.display = 'none';
        }
      }

      // Call for price handling
      var isCfp = card.dataset.callForPrice === '1';
      var cfpMode = (window.dcLang && window.dcLang.call_for_price_mode) || 'request';
      var cfpPhone = String((window.dcLang && window.dcLang.call_for_price_phone) || '').trim();
      var cfpChannels = (window.dcLang && Array.isArray(window.dcLang.call_for_price_channels))
        ? window.dcLang.call_for_price_channels
        : [];
      var canCall = cfpMode === 'call' && cfpPhone !== '';
      var writeMode = cfpMode === 'call' && !canCall && cfpChannels.length > 0;

      var priceWrap = document.getElementById('qv-price-wrap');
      var addBtn = document.getElementById('qv-add-btn');
      var callBtn = document.getElementById('qv-call-btn');
      var callText = document.getElementById('qv-call-text');

      if (isCfp) {
        if (priceWrap) priceWrap.style.display = 'none';
        if (oldPriceEl) oldPriceEl.style.display = 'none';
        if (badgeEl) badgeEl.style.display = 'none';
        if (savingsEl) savingsEl.style.display = 'none';
        if (addBtn) addBtn.classList.add('hidden');
        if (callBtn) {
          callBtn.classList.remove('hidden');
          clearCfpWriteMenu(callBtn);
          callBtn.removeAttribute('data-dc-cfp-request');
          callBtn.removeAttribute('data-product-id');

          var callIcon = callBtn.querySelector('i[data-lucide]');

          if (callText) {
            if (writeMode) {
              callText.textContent = dcLangText('text_cfp_write', 'Write to us');
            } else if (canCall) {
              callText.textContent = dcLangText('text_call_for_price', 'Contact for price');
            } else {
              callText.textContent = dcLangText('text_call_for_price_request', 'Request price');
            }
          }

          if (writeMode) {
            // No store phone: offer the configured messengers, then e-mail.
            callBtn.setAttribute('href', '#');
            callBtn.setAttribute('data-dc-cfp-write-toggle', '');
            callBtn.setAttribute('aria-haspopup', 'true');
            callBtn.setAttribute('aria-expanded', 'false');

            if (callBtn.parentElement) {
              callBtn.parentElement.classList.add('relative');
              callBtn.insertAdjacentElement('afterend', buildCfpWriteMenu(cfpChannels));
            }

            if (callIcon) callIcon.setAttribute('data-lucide', 'message-circle');
          } else if (canCall) {
            callBtn.setAttribute('href', 'tel:' + cfpPhone);
            if (callIcon) callIcon.setAttribute('data-lucide', 'phone');
          } else {
            // Request mode (also the fallback when there is no phone and no channel).
            callBtn.setAttribute('href', '#');
            callBtn.setAttribute('data-dc-cfp-request', '');
            callBtn.setAttribute('data-product-id', productId);
            if (callIcon) callIcon.setAttribute('data-lucide', 'message-circle-question');
            if (typeof window.dcUpdateCfpQtySource === 'function') {
              window.dcUpdateCfpQtySource(callBtn, minimum);
            }
          }
        }
      } else {
        if (priceWrap) priceWrap.style.display = '';
        if (addBtn) {
          if (isInStock) {
            addBtn.classList.remove('hidden');
          } else {
            addBtn.classList.add('hidden');
          }
        }
        if (callBtn) {
          clearCfpWriteMenu(callBtn);
          callBtn.classList.add('hidden');
        }
      }

      // Wire add to cart button
      if (addBtn && !isCfp && isInStock) {
        addBtn.onclick = () => {
          if (typeof cart !== 'undefined' && cart.add) {
            cart.add(productId, minimum);
          } else if (window.cart && window.cart.add) {
            window.cart.add(productId, minimum);
          }
          this.close();
        };
        // Localize add button text if available
        try {
          addBtn.textContent = (window.dcLang && window.dcLang.button_cart) ? window.dcLang.button_cart : (window.button_cart ? window.button_cart : 'Add to Cart');
        } catch (e) {}
      }
    },

    /**
     * Get modal element — create if doesn't exist
     * @private
     */
    _getModal: function() {
      let modal = document.getElementById(this.options.modalId);
      
      if (!modal) {
        modal = document.createElement('div');
        modal.id = this.options.modalId;
        modal.className = 'fixed inset-0 z-[65] flex items-center justify-center p-4 opacity-0 pointer-events-none transition-opacity duration-300';
        
        // Overlay
        const overlay = document.createElement('div');
        overlay.className = 'absolute inset-0 bg-black/50 backdrop-blur-sm';
        overlay.onclick = () => this.close();
        modal.appendChild(overlay);
        
        document.body.appendChild(modal);
      }
      
      return modal;
    },

    /**
     * Get panel element inside modal — create if doesn't exist
     * @private
     */
    _getPanel: function() {
      let modal = this._getModal();
      let panel = modal.querySelector(`#${this.options.panelId}`);

      if (!panel) {
        // Create wrapper for panel content
        const wrapper = document.createElement('div');
        wrapper.innerHTML = this._buildPanelHTML();
        panel = wrapper.firstElementChild;
        panel.id = this.options.panelId;
        modal.appendChild(panel);
      }

      return panel;
    },

    /**
     * Build panel HTML structure (matches index.html design)
     * @private
     */
    _buildPanelHTML: function() {
      return `<div id="qv-panel" class="relative bg-white rounded-3xl shadow-2xl w-full max-w-2xl overflow-hidden transform transition-all translate-y-6 opacity-0">
  <!-- Close button -->
  <button onclick="QuickView.close()" class="absolute top-4 right-4 z-10 w-9 h-9 rounded-xl bg-gray-100 hover:bg-gray-200 flex items-center justify-center transition">
    <i data-lucide="x" class="w-4 h-4 text-gray-600"></i>
  </button>
  
  <!-- Content -->
  <div class="flex flex-col sm:flex-row max-h-[90vh]">
    <!-- Image -->
    <div class="sm:w-56 flex-shrink-0 bg-gray-50 flex items-center justify-center">
      <img id="qv-img" src="" alt="" class="w-full h-56 sm:h-full object-cover" />
    </div>
    
    <!-- Details -->
    <div class="p-6 flex flex-col gap-3 flex-1 overflow-y-auto">
      <span id="qv-category" class="text-xs text-blue-600 font-bold uppercase tracking-widest"></span>
      <h2 id="qv-name" class="text-xl font-extrabold text-gray-900 leading-snug"></h2>
      <p id="qv-model" class="text-xs text-gray-500 -mt-1"></p>
      
      <!-- Stars & Rating -->
      <div class="flex items-center gap-2">
        <div id="qv-stars" class="flex text-base"></div>
        <span id="qv-rating" class="text-sm text-gray-500"></span>
      </div>
      
      <!-- Price -->
      <div id="qv-price-wrap" class="flex items-baseline gap-2">
        <span id="qv-price" class="text-2xl font-extrabold text-gray-900"></span>
        <span id="qv-old-price" class="text-base text-gray-400 line-through" style="display:none;"></span>
        <span id="qv-badge" class="text-xs font-bold bg-red-500 text-white px-2 py-0.5 rounded-lg" style="display:none;"></span>
      </div>
      <div id="qv-savings" class="text-sm font-semibold text-green-600 mt-1" style="display:none;"></div>

      <!-- Stock status -->
      <div id="qv-stock-wrap" class="hidden flex items-center gap-1.5 text-sm font-semibold">
        <i id="qv-stock-icon" data-lucide="check" class="w-4 h-4"></i>
        <span id="qv-stock"></span>
      </div>
      
      <!-- Description -->
      <p id="qv-description" class="text-gray-500 text-sm leading-relaxed"></p>
      
      <!-- Features (icons on the left, text injected by JS) -->
      <ul id="qv-features" class="text-sm text-gray-600 space-y-1.5"></ul>

      <!-- View full product link -->
      <a id="qv-view-full" href="#" class="text-sm text-blue-600 hover:text-blue-700 font-semibold inline-flex items-center gap-1 transition">
        <i data-lucide="external-link" class="w-4 h-4"></i>
        <span id="qv-view-full-text"></span>
      </a>
      
      <!-- Actions -->
      <div class="flex gap-3 mt-4">
        <button id="qv-add-btn" class="flex-1 py-3 bg-blue-600 hover:bg-blue-700 text-white font-bold rounded-xl transition text-sm shadow-md shadow-blue-200">Add to Cart</button>
        <a id="qv-call-btn" href="tel:" class="hidden flex-1 py-3 bg-blue-600 hover:bg-blue-700 text-white font-bold rounded-xl transition text-sm shadow-md shadow-blue-200 inline-flex items-center justify-center gap-2 whitespace-nowrap">
          <i data-lucide="message-circle-question" class="w-4 h-4"></i>
          <span id="qv-call-text">Contact for price</span>
        </a>
        <button id="qv-wishlist-btn" class="w-11 h-11 rounded-xl border border-gray-200 hover:border-rose-300 hover:bg-rose-50 flex items-center justify-center transition flex-shrink-0">
          <i data-lucide="heart" class="w-5 h-5 text-gray-400"></i>
        </button>
      </div>
    </div>
  </div>
</div>`;
    },

    /**
     * Set element content (text or attribute)
     * @private
     */
    _setElementContent: function(elementId, content, attrName = null) {
      const el = document.getElementById(elementId);
      if (!el) return;

      if (attrName) {
        el.setAttribute(attrName, content);
      } else {
        el.textContent = content;
      }

      // Sale price is red, regular price is dark — switch class when a
      // discounted price (old price present) is shown in the price element.
      if (elementId === 'qv-price') {
        const oldPriceEl = document.getElementById('qv-old-price');
        const onSale = oldPriceEl && oldPriceEl.style.display !== 'none' && oldPriceEl.textContent.trim() !== '';
        el.classList.toggle('text-red-600', onSale);
        el.classList.toggle('text-gray-900', !onSale);
      }
    },

    /**
     * Render star rating HTML with half-star support (e.g. 4.5 shows four
     * full stars plus one partially filled star).
     * @private
     */
    _renderStars: function(rating = 0) {
      let html = '';

      for (let i = 1; i <= 5; i++) {
        const diff = rating - (i - 1);

        if (diff >= 1) {
          html += '<span class="text-amber-500">★</span>';
        } else if (diff > 0) {
          const pct = Math.round(diff * 100);
          html += '<span class="relative inline-block"><span class="text-gray-300">★</span><span class="absolute inset-0 overflow-hidden text-amber-500" style="width: ' + pct + '%">★</span></span>';
        } else {
          html += '<span class="text-gray-300">★</span>';
        }
      }

      return html;
    },

    _renderFeatures: function(features) {
      if (!Array.isArray(features)) {
        return '';
      }

      const sorted = features.slice().sort(function(a, b) {
        return (parseInt(a && a.sort_order, 10) || 0) - (parseInt(b && b.sort_order, 10) || 0);
      });

      const rows = sorted.map((feature) => {
        if (!feature || typeof feature !== 'object') {
          return '';
        }

        const icon = this._safeIconName(feature.icon || 'check');
        const title = (feature.title || '').toString().trim();
        const text = (feature.text || '').toString().trim();
        const content = (title && text) ? (title + ': ' + text) : (text || title);

        if (!content) {
          return '';
        }

        return `<li class="flex items-center gap-3"><i data-lucide="${icon}" class="w-4 h-4 text-teal-500 flex-shrink-0"></i><span class="qv-feature-text">${this._escapeHtml(content)}</span></li>`;
      });

      return rows.join('');
    },

    _safeIconName: function(iconName) {
      const normalized = String(iconName || '').toLowerCase();
      return /^[a-z0-9\-]+$/.test(normalized) ? normalized : 'check';
    },

    _escapeHtml: function(value) {
      return String(value)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
    },

    /**
     * Parse numeric value from formatted price string
     * Handles both $1,234.56 and 1.234,56 formats
     * @private
     */
    _parsePriceValue: function(str) {
      if (!str) return 0;
      var cleaned = str.replace(/[^0-9.,]/g, '');
      if (cleaned.indexOf(',') > -1 && cleaned.indexOf('.') > -1) {
        cleaned = cleaned.replace(/,/g, '');
      } else if (cleaned.indexOf(',') > -1) {
        cleaned = cleaned.replace(',', '.');
      }
      return parseFloat(cleaned) || 0;
    }
  };

  // Apply wishlist active state to a button element
  QuickView._applyWishlistState = function(btn, active) {
    const icon = btn.querySelector('[data-lucide="heart"]');
    if (active) {
      btn.classList.add('bg-rose-50', 'border-rose-200');
      btn.classList.remove('border-gray-200');
      if (icon) { icon.classList.add('text-rose-500', 'fill-rose-400'); icon.classList.remove('text-gray-400', 'text-gray-500'); }
    } else {
      btn.classList.remove('bg-rose-50', 'border-rose-200');
      btn.classList.add('border-gray-200');
      if (icon) { icon.classList.remove('text-rose-500', 'fill-rose-400'); icon.classList.add('text-gray-400'); }
    }
  };

  QuickView._applyCompareState = function(btn, active) {
    const icon = btn.querySelector('[data-lucide="chart-no-axes-column"]');
    if (active) {
      btn.classList.add('bg-blue-50', 'border-blue-200');
      btn.classList.add('in-wishlist');
      btn.classList.remove('border-gray-200');
      if (icon) { icon.classList.add('text-blue-600'); icon.classList.remove('text-gray-400', 'text-gray-500'); }
    } else {
      btn.classList.remove('bg-blue-50', 'border-blue-200');
      btn.classList.remove('in-wishlist');
      btn.classList.add('border-gray-200');
      if (icon) { icon.classList.remove('text-blue-600'); icon.classList.add('text-gray-400'); }
    }
  };

  function getCompareCountFromDom() {
    const badge = document.querySelector('#compare-total span');
    if (!badge) {
      return 0;
    }

    const parsed = parseInt(badge.textContent, 10);
    return Number.isNaN(parsed) ? 0 : parsed;
  }

  function updateCompareCountInDom(total) {
    const badge = document.querySelector('#compare-total span');
    if (badge) {
      badge.textContent = String(total);
      badge.classList.toggle('hidden', total <= 0);
    }
  }

  function updateWishlistCountInDom(total) {
    const badge = document.querySelector('#wishlist-total span');
    if (badge) {
      badge.textContent = String(total);
      badge.classList.toggle('hidden', total <= 0);
    }
  }

  // Keep the in-memory wishlist key list in sync with add/remove actions so
  // dcRefreshWishlistState() reflects the latest state.
  function syncWishlistKeys(add, key) {
    const keys = Array.isArray(window.dcWishlistKeys) ? window.dcWishlistKeys.map(String) : [];
    const idx = keys.indexOf(String(key));

    if (add && idx === -1) {
      keys.push(String(key));
    } else if (!add && idx !== -1) {
      keys.splice(idx, 1);
    }

    window.dcWishlistKeys = keys;
  }

  // Line key used by wishlist/compare state: "productId" for the base product,
  // "productId:variantId" for a specific variant.
  function lineKey(productId, variantId) {
    const vid = parseInt(variantId, 10);
    return vid > 0 ? String(productId) + ':' + vid : String(productId);
  }

  // Re-render the wishlist button state for the currently open variant.
  // Reads the full key list from window.dcWishlistKeys (server-provided).
  window.dcRefreshWishlistState = function() {
    const btn = document.getElementById('dc-wishlist-btn');
    if (!btn) {
      return;
    }

    const productId = btn.getAttribute('data-product-id');
    if (!productId) {
      return;
    }

    const variantId = (window.dcCurrentVariant && window.dcCurrentVariant.variant_id) ? window.dcCurrentVariant.variant_id : 0;
    const key = lineKey(productId, variantId);
    const keys = Array.isArray(window.dcWishlistKeys) ? window.dcWishlistKeys.map(String) : [];
    const active = keys.indexOf(key) !== -1;

    btn.dataset.inWishlist = active ? '1' : '0';
    btn.setAttribute('data-variant-id', String(variantId));
    QuickView._applyWishlistState(btn, active);
  };

  // Re-render the compare button state for the currently open variant.
  window.dcRefreshCompareState = function() {
    const btn = document.getElementById('dc-compare-btn');
    if (!btn) {
      return;
    }

    const productId = btn.getAttribute('data-product-id');
    if (!productId) {
      return;
    }

    const variantId = (window.dcCurrentVariant && window.dcCurrentVariant.variant_id) ? window.dcCurrentVariant.variant_id : 0;
    const key = lineKey(productId, variantId);
    const active = compareState.ids.has(String(key));

    btn.dataset.inCompare = active ? '1' : '0';
    btn.setAttribute('data-variant-id', String(variantId));
    QuickView._applyCompareState(btn, active);

    if (window.compare && typeof window.compare._setActive === 'function') {
      window.compare._setActive(productId, active);
    }
  };

  function showNotice(message) {
    if (!message) {
      return;
    }

    if (typeof window.dcShowToast === 'function') {
      window.dcShowToast(message);
    }
  }

  const compareState = {
    ids: new Set(Array.isArray(window.dcCompareIds) ? window.dcCompareIds.map(function(id) { return String(id); }) : [])
  };

  function isProductInCompare(key, card) {
    if (card && card.dataset && card.dataset.inCompare === '1') {
      return true;
    }

    return compareState.ids.has(String(key));
  }

  function requestCompare(action, key) {
    const pid = String(key).split(':')[0];
    const vid = String(key).indexOf(':') > -1 ? String(key).split(':')[1] : '';

    let body = 'product_id=' + encodeURIComponent(pid) + '&csrf_token=' + encodeURIComponent(window.dcCsrfToken || '');

    if (vid) {
      body += '&variant_id=' + encodeURIComponent(vid);
    }

    return fetch('index.php?route=product/compare/' + action, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/x-www-form-urlencoded',
        'X-Requested-With': 'XMLHttpRequest'
      },
      body: body
    }).then(function(response) {
      return response.json();
    }).then(function(json) {
      if (json && typeof json.total !== 'undefined') {
        updateCompareCountInDom(json.total);
      }

      if (json && json.success) {
        showNotice(json.success);
      }

      return json;
    }).catch(function() {
      return null;
    });
  }

  function ensureCompareApi() {
    if (window.compare && typeof window.compare.add === 'function' && typeof window.compare.remove === 'function') {
      return;
    }

    window.compare = {
      add: function(key) {
        return requestCompare('add', key);
      },
      remove: function(key) {
        return requestCompare('remove', key);
      }
    };
  }

  function applyCompareStateForProduct(key, active) {
    document.querySelectorAll(`.product-card[data-id="${key}"]`).forEach(function(card) {
      card.dataset.inCompare = active ? '1' : '0';
      const compareBtn = card.querySelector('.compare-btn');
      if (compareBtn) {
        compareBtn.dataset.inCompare = active ? '1' : '0';
        QuickView._applyCompareState(compareBtn, active);
      }
    });
  }

  window.dcToggleCompare = function(productId, clickedBtn, variantId) {
    // Compare store toggle off: never call the (blocked) endpoint.
    if (window.dcCompareEnabled === false) {
      return;
    }

    const key = lineKey(productId, variantId);
    const card = document.querySelector(`.product-card[data-id="${productId}"]`);
    const isInCompare = clickedBtn
      ? (clickedBtn.dataset.inCompare === '1' || clickedBtn.closest('.product-card') && clickedBtn.closest('.product-card').dataset.inCompare === '1')
      : isProductInCompare(key, card);

    const fallbackCount = getCompareCountFromDom();

    if (isInCompare) {
      const request = requestCompare('remove', key);
      applyCompareStateForProduct(key, false);
      compareState.ids.delete(key);

      if (clickedBtn) {
        clickedBtn.dataset.inCompare = '0';
        QuickView._applyCompareState(clickedBtn, false);
      }

      if (typeof window.dcRefreshCompareState === 'function') { window.dcRefreshCompareState(); }

      if (request && typeof request.then === 'function') {
        request.then(function(json) {
          if (!json || typeof json.total === 'undefined') {
            updateCompareCountInDom(Math.max(0, fallbackCount - 1));
          }
        });
      }
    } else {
      const request = requestCompare('add', key);
      applyCompareStateForProduct(key, true);
      compareState.ids.add(key);

      if (clickedBtn) {
        clickedBtn.dataset.inCompare = '1';
        QuickView._applyCompareState(clickedBtn, true);
      }

      if (typeof window.dcRefreshCompareState === 'function') { window.dcRefreshCompareState(); }

      if (request && typeof request.then === 'function') {
        request.then(function(json) {
          if (!json || typeof json.total === 'undefined') {
            updateCompareCountInDom(fallbackCount + 1);
          }
        });
      }
    }
  };

  function createCompareButton(key, isActive) {
    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'compare-btn wishlist-btn block mt-2 w-8 h-8 rounded-full bg-white shadow-md border border-gray-200 flex items-center justify-center hover:bg-blue-50 transition';
    // Localised by the header (`window.dcCompareLabel` = the `button_compare`
    // string): a screen reader on a translated storefront must not announce an
    // English label.
    button.setAttribute('aria-label', window.dcCompareLabel || 'Add to compare');
    button.dataset.inCompare = isActive ? '1' : '0';
    button.dataset.key = String(key);
    button.innerHTML = '<i data-lucide="chart-no-axes-column" class="w-3.5 h-3.5 text-gray-400"></i>';
    button.addEventListener('click', function(event) {
      event.stopPropagation();
      window.dcToggleCompare(String(key).split(':')[0], button, String(key).split(':')[1] || 0);
    });

    QuickView._applyCompareState(button, isActive);
    return button;
  }

  function ensureCompareButtons(root) {
    // Compare store toggle off: no compare buttons anywhere.
    if (window.dcCompareEnabled === false) {
      return;
    }

    const scope = root || document;
    const cards = scope.querySelectorAll('.product-card[data-id]');

    cards.forEach(function(card) {
      const productId = card.dataset.id;
      const wishlistBtn = card.querySelector('.wishlist-btn:not(.compare-btn)');

      // Anchor on the card actions wrapper, not on the wishlist button:
      // with the wishlist switched off that button is not rendered, but
      // the compare button must still appear on its own.
      const actionWrap = wishlistBtn ? wishlistBtn.parentElement : card.querySelector('[data-card-actions]');

      if (!productId || !actionWrap) {
        return;
      }

      if (actionWrap.querySelector('.compare-btn')) {
        return;
      }

      const key = lineKey(productId, 0);
      const isActive = isProductInCompare(key, card);
      card.dataset.inCompare = isActive ? '1' : '0';
      actionWrap.appendChild(createCompareButton(key, isActive));
    });

    if (window.lucide) {
      lucide.createIcons();
    }
  }

  function observeProductCardChanges() {
    const observer = new MutationObserver(function(mutations) {
      let hasNewCards = false;

      for (const mutation of mutations) {
        if (!mutation.addedNodes || mutation.addedNodes.length === 0) {
          continue;
        }

        for (const node of mutation.addedNodes) {
          if (!(node instanceof HTMLElement)) {
            continue;
          }

          if (node.matches('.product-card') || node.querySelector('.product-card')) {
            hasNewCards = true;
            break;
          }
        }

        if (hasNewCards) {
          break;
        }
      }

      if (hasNewCards) {
        ensureCompareButtons(document);
      }
    });

    observer.observe(document.body, { childList: true, subtree: true });
  }

  // Global function for onclick handlers
  window.openQuickView = function(productId) {
    QuickView.open(productId);
  };

  window.closeQuickView = function() {
    QuickView.close();
  };

  // Global helper: toggle wishlist state for a product (or a product variant)
  window.dcAddToWishlist = function(productId, clickedBtn, variantId) {
    // Wishlist store toggle off: never call the (blocked) endpoint.
    if (window.dcWishlistEnabled === false) {
      return;
    }

    const key = lineKey(productId, variantId);

    // Determine current state from the clicked button or any matching card
    const card = document.querySelector(`.product-card[data-id="${productId}"]`);
    const isInWishlist = clickedBtn
      ? (clickedBtn.dataset.inWishlist === '1' || clickedBtn.closest('.product-card') && clickedBtn.closest('.product-card').dataset.inWishlist === '1')
      : (card && card.dataset.inWishlist === '1');

    let body = 'product_id=' + encodeURIComponent(productId) + '&csrf_token=' + encodeURIComponent(window.dcCsrfToken || '');

    if (key.indexOf(':') > -1) {
      body += '&variant_id=' + encodeURIComponent(key.split(':')[1]);
    }

    if (isInWishlist) {
      // Reflect the change immediately: drop the key before any re-render so
      // dcRefreshWishlistState() (variant switch / card state) sees it gone.
      syncWishlistKeys(false, key);

      // Remove from wishlist
      fetch('index.php?route=account/wishlist/remove', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: body
      }).then(function(response) {
        return response.json();
      }).then(function(json) {
        if (json && json.total !== undefined) {
          updateWishlistCountInDom(json.total);
        }
        // Update all matching card buttons
        document.querySelectorAll(`.product-card[data-id="${productId}"]`).forEach(function(c) {
          c.dataset.inWishlist = '0';
          const btn = c.querySelector('.wishlist-btn');
          if (btn) { btn.dataset.inWishlist = '0'; QuickView._applyWishlistState(btn, false); }
        });
        if (clickedBtn) { clickedBtn.dataset.inWishlist = '0'; QuickView._applyWishlistState(clickedBtn, false); }
        const qvBtn = document.getElementById('qv-wishlist-btn');
        if (qvBtn) { qvBtn.dataset.inWishlist = '0'; QuickView._applyWishlistState(qvBtn, false); }
        if (typeof window.dcRefreshWishlistState === 'function') { window.dcRefreshWishlistState(); }
      }).catch(function() {
        // Keep the UI consistent even if the remove request failed to parse
        if (clickedBtn) { clickedBtn.dataset.inWishlist = '0'; QuickView._applyWishlistState(clickedBtn, false); }
        if (typeof window.dcRefreshWishlistState === 'function') { window.dcRefreshWishlistState(); }
      });
    } else {
      // Add to wishlist — window.wishlist.add (common/cart) performs the
      // request and syncs dcWishlistKeys + badge from the server response.
      if (typeof wishlist !== 'undefined' && wishlist.add) {
        wishlist.add(productId, key.indexOf(':') > -1 ? key.split(':')[1] : 0);
      } else if (window.wishlist && window.wishlist.add) {
        window.wishlist.add(productId, key.indexOf(':') > -1 ? key.split(':')[1] : 0);
      }

      // Reflect the change immediately: add the key before any re-render so
      // dcRefreshWishlistState() (variant switch / card state) sees it active.
      syncWishlistKeys(true, key);

      // Update all matching card buttons
      document.querySelectorAll(`.product-card[data-id="${productId}"]`).forEach(function(c) {
        c.dataset.inWishlist = '1';
        const btn = c.querySelector('.wishlist-btn');
        if (btn) { btn.dataset.inWishlist = '1'; QuickView._applyWishlistState(btn, true); }
      });
      if (clickedBtn) { clickedBtn.dataset.inWishlist = '1'; QuickView._applyWishlistState(clickedBtn, true); }
      const qvBtn = document.getElementById('qv-wishlist-btn');
      if (qvBtn) { qvBtn.dataset.inWishlist = '1'; QuickView._applyWishlistState(qvBtn, true); }
      if (typeof window.dcRefreshWishlistState === 'function') { window.dcRefreshWishlistState(); }
    }
  };

  // Expose QuickView globally
  window.QuickView = QuickView;

  // Auto-init when window loads
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => {
      QuickView.init();
      ensureCompareButtons(document);
      observeProductCardChanges();
      // The variant matrix runs before this script's DOMContentLoaded
      // handler, so dcCurrentVariant is already set: re-apply the wishlist /
      // compare button state from the server-provided key lists. The server
      // only knows the variant from ?variant_id, so on a plain reload of a
      // variant page it renders the button inactive.
      if (typeof window.dcRefreshWishlistState === 'function') { window.dcRefreshWishlistState(); }
      if (typeof window.dcRefreshCompareState === 'function') { window.dcRefreshCompareState(); }
    });
  } else {
    QuickView.init();
    ensureCompareButtons(document);
    observeProductCardChanges();
    if (typeof window.dcRefreshWishlistState === 'function') { window.dcRefreshWishlistState(); }
    if (typeof window.dcRefreshCompareState === 'function') { window.dcRefreshCompareState(); }
  }

  // Close on Escape key
  document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
      QuickView.close();
    }
  });

})();
