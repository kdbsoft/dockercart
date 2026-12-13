<?php
// Heading
$_['heading_title']     = 'Настройки темы';

// Text
$_['text_extension']    = 'Дополнения';
$_['text_success']      = 'Успешно: Настройки темы сохранены.';
$_['text_edit']         = 'Редактировать настройки темы';
$_['text_enabled']      = 'Включен';
$_['text_disabled']     = 'Отключен';
$_['text_home']         = 'Главная';

// Entry labels
$_['entry_call_for_price_status'] = 'Показать кнопку «Цена по запросу»';
$_['entry_call_for_price_mode'] = 'Режим кнопки «Цена по запросу»';
$_['entry_sale_timer_status'] = 'Показывать таймеры акций';
$_['entry_show_open_hours'] = 'Показывать график работы в шапке';
$_['entry_logo_dark']   = 'Логотип на тёмном фоне';
$_['entry_logo_light']  = 'Логотип на светлом фоне';
$_['entry_favicon_master'] = 'Основное изображение favicon';
$_['entry_menu_type']   = 'Тип меню категорий';
$_['entry_brand_color'] = 'Фирменный цвет темы';
$_['entry_social_block'] = 'Иконки и ссылки соцсетей';
$_['entry_social_icon']  = 'Иконка';
$_['entry_social_link']  = 'Ссылка';
$_['entry_payment_block'] = 'Платёжные иконки';
$_['entry_messenger_block'] = 'Иконки мессенджеров';
$_['entry_messenger_name'] = 'Название';
$_['entry_payment_image'] = 'Изображение оплаты';
$_['entry_payment_link']  = 'Ссылка (опционально)';
$_['entry_features_product'] = 'Особенности в карточке товара';
$_['entry_features_category'] = 'Особенности в категориях';
$_['entry_features_quickview'] = 'Особенности в быстром просмотре';
$_['entry_feature_icon'] = 'Иконка';
$_['entry_feature_title'] = 'Заголовок';
$_['entry_feature_text'] = 'Описание';
$_['entry_feature_sort_order'] = 'Порядок сортировки';
$_['entry_header_links'] = 'Ссылки в шапке';
$_['entry_footer_links'] = 'Ссылки в подвале';
$_['entry_link_title']   = 'Название ссылки';
$_['entry_link_url']     = 'URL ссылки';

// Help texts
$_['help_logo_dark']    = 'Версия для тёмного фона (футер, тёмные блоки). Рекомендуется белый или светлый вариант логотипа. Если пусто — в футере показывается название магазина текстом.';
$_['help_logo_light']   = 'Версия для светлого фона (шапка, светлые блоки). Если не указан — будет использован логотип магазина из общих настроек.';
$_['text_logo_preview_light'] = 'Превью на светлом';
$_['text_logo_preview_dark']  = 'Превью на тёмном';
$_['help_favicon_master'] = 'Единое исходное изображение для всех размеров favicon (16x16 до 128x128 + Apple touch icon).';
$_['help_favicon_master_hint'] = 'Рекомендуем загрузить квадратный PNG 128x128. Тема автоматически сгенерирует нужные размеры favicon и добавит их в header.';
$_['help_menu_type']    = 'Выберите отображение категорий в шапке: классическое горизонтальное меню или вертикальное выпадающее меню по кнопке.';
$_['help_brand_color']  = 'Один hex-цвет, которым платная тема красит акценты (кнопки, ссылки, активные состояния). Оттенок при наведении, светлый фон плашек и контрастный цвет текста тема рассчитывает сама. Оставьте поле пустым, чтобы сохранить палитру темы.';
$_['help_brand_color_pro'] = 'Работает только на платных темах DockerCart. Встроенная бесплатная тема использует собственную синюю палитру и значение игнорирует.';
$_['text_brand_color_pro'] = 'PRO';
$_['text_brand_color_placeholder'] = '#2563eb';
$_['text_brand_color_state_paid'] = 'Активная тема «%s» применяет фирменный цвет.';
$_['text_brand_color_state_free'] = 'Сейчас активна встроенная бесплатная тема «%s»: цвет сохранится, но применится только после переключения на платную тему.';
$_['text_brand_color_token_brand'] = 'Основной';
$_['text_brand_color_token_hover'] = 'Наведение';
$_['text_brand_color_token_soft'] = 'Фон плашек';
$_['text_brand_color_token_contrast'] = 'Текст на цвете';
$_['button_brand_color_reset'] = 'Сбросить';
$_['help_call_for_price_status'] = 'При включении для товаров с нулевой ценой вместо цены будет показываться кнопка «Цена по запросу». Отдельные товары могут переопределять это поведение в настройках на вкладке «Данные».';
$_['help_call_for_price_mode'] = 'Звонок: кнопка набирает телефон магазина (ссылка tel:). Если телефон не указан, кнопка становится «Написать»: сначала мессенджеры магазина, затем e-mail. Запрос: кнопка открывает окно с формой запроса (имя, телефон, комментарий) и создаёт заказ в 1 клик со статусом «Ожидает запроса».';
$_['text_call_for_price_mode_call'] = 'Звонок (ссылка на телефон)';
$_['text_call_for_price_mode_request'] = 'Запрос (форма заказа в 1 клик)';
$_['help_sale_timer_status'] = 'Показывать таймер обратного отсчёта на товарах с действующей акционной ценой (до даты окончания акции). Если отключено — акционная цена показывается без таймера.';
$_['help_show_open_hours'] = 'Показывать график работы рядом с телефоном в верхней панели шапки. По умолчанию выключено.';
$_['help_social_block']   = 'Настройте до 4 соцсетей: выберите иконку и укажите ссылку. Если ссылка пустая — иконка не выводится в футере.';
$_['entry_messenger_fab_status'] = 'Мессенджеры на странице товара';
$_['help_messenger_fab_status']  = 'Показывать кнопки контактов мессенджеров на странице товара, под блоком features. Включено по умолчанию.';
$_['help_payment_block']  = 'Загрузите иконки платёжных систем (картинки). Если изображение не указано — элемент не выводится в футере.';
$_['help_messenger_block'] = 'Настройте иконки и ссылки мессенджеров для виджета FAB и резервной кнопки «Написать». Пустое изображение скрывает иконку FAB; для «Написать» достаточно ссылки.';
$_['help_theme_features']   = 'Эти блоки особенностей используются на странице товара, в категориях и в быстром просмотре. Можно добавлять любое количество строк, все поля мультиязычные.';
$_['help_header_links']  = 'Пользовательские ссылки в навигации шапки после информационных страниц. Пустое название или URL = ссылка не отображается.';
$_['help_footer_links']  = 'Пользовательские ссылки в колонке Информация подвала после информационных страниц. Пустое название или URL = ссылка не отображается.';

// Menu type labels
$_['text_menu_horizontal'] = 'Горизонтальное';
$_['text_menu_vertical']   = 'Вертикальное';

// Buttons
$_['button_save']       = 'Сохранить';
$_['button_cancel']     = 'Отмена';
$_['button_image']      = 'Выбрать';
$_['button_clear']      = 'Очистить';
$_['button_add_social'] = 'Добавить соцсеть';
$_['button_add_payment']= 'Добавить иконку оплаты';
$_['button_add_messenger'] = 'Добавить мессенджер';
$_['button_add_feature'] = 'Добавить особенность';
$_['button_add_header_link'] = 'Добавить ссылку шапки';
$_['button_add_footer_link'] = 'Добавить ссылку подвала';

// Section headings
$_['text_tab_general']             = 'Основные';
$_['text_tab_general_subtitle']    = 'Тип меню, логотипы, фавикон и фирменный цвет';
$_['text_tab_social_payments']     = 'Соцсети и оплата';
$_['text_tab_social_payments_subtitle'] = 'Ссылки на соцсети, виджет мессенджеров и иконки оплаты';
$_['text_tab_features']            = 'Особенности';
$_['text_tab_features_subtitle']   = 'Блоки особенностей для товара, категорий и быстрого просмотра';
$_['text_tab_links']               = 'Ссылки';
$_['text_tab_links_subtitle']      = 'Пользовательские ссылки навигации для шапки и подвала';
$_['text_tab_custom_code']         = 'Свой код';
$_['text_tab_custom_code_subtitle'] = 'Свой CSS и JavaScript';
$_['text_section_general'] = 'Настройки модуля';
$_['text_section_logos']   = 'Логотипы';

$_['text_search_icons']    = 'Поиск иконки...';
$_['text_multilingual_settings'] = 'Мультиязычный контент';
$_['text_choose_icon'] = 'Выберите иконку';
$_['entry_custom_css'] = 'Свой CSS';
$_['entry_custom_js'] = 'Свой JavaScript';
$_['help_custom_css'] = 'Свой CSS-код, который будет вставлен в <head> каждой страницы.';
$_['help_custom_js'] = 'Свой JavaScript-код, который будет вставлен перед закрывающим тегом </body>.';
$_['help_custom_code_superuser'] = 'Менять свой CSS/JavaScript может только группа Администратор: этот код выполняется в браузере каждого посетителя магазина.';
$_['text_close'] = 'Закрыть';
$_['text_icon_picker_aria'] = 'Выбор иконки';

// Column
$_['column_action'] = 'Действие';

// Default feature content
$_['text_default_product_feature_1_title'] = 'Доставка';
$_['text_default_product_feature_1_text'] = 'Бесплатная доставка';
$_['text_default_product_feature_2_title'] = 'Гарантия';
$_['text_default_product_feature_2_text'] = 'Официальная гарантия';
$_['text_default_product_feature_3_title'] = 'Возврат';
$_['text_default_product_feature_3_text'] = 'Возврат в течение 14 дней';

$_['text_default_category_feature_1_title'] = 'Глубина каталога';
$_['text_default_category_feature_1_text'] = '%s+ товаров в %s подкатегориях';
$_['text_default_category_feature_2_title'] = 'Покрытие брендов';
$_['text_default_category_feature_2_text'] = '%s мировых брендов и проверенных поставщиков';
$_['text_default_category_feature_3_title'] = 'Поддержка';
$_['text_default_category_feature_3_text'] = 'Экспертная помощь до и после покупки';

$_['text_default_quickview_feature_1_title'] = '';
$_['text_default_quickview_feature_1_text'] = 'Бесплатная доставка этого товара.';
$_['text_default_quickview_feature_2_title'] = '';
$_['text_default_quickview_feature_2_text'] = '2-летняя гарантия производителя';
$_['text_default_quickview_feature_3_title'] = '';
$_['text_default_quickview_feature_3_text'] = 'Возврат без проблем в течение 30 дней.';

// Errors
$_['error_permission']  = 'Внимание: У вас нет прав на изменение этого модуля!';
$_['error_brand_color'] = 'Внимание: Фирменный цвет должен быть в формате #2563eb или #26e.';
