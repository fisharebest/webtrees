/**
 * webtrees: online genealogy
 * Copyright (C) 2026 webtrees development team
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 * You should have received a copy of the GNU General Public License
 * along with this program. If not, see <http://www.gnu.org/licenses/>.
 */

import tinymce from 'tinymce/tinymce';
import 'tinymce/icons/default/icons';
import 'tinymce/models/dom/model';
import 'tinymce/themes/silver/theme';

// Skins for light and dark pages.
import 'tinymce/skins/ui/oxide/skin.js';
import 'tinymce/skins/ui/oxide/content.js';
import 'tinymce/skins/ui/oxide-dark/skin.js';
import 'tinymce/skins/ui/oxide-dark/content.js';
import 'tinymce/plugins/advlist';
import 'tinymce/plugins/autolink';
import 'tinymce/plugins/code';
import 'tinymce/plugins/image';
import 'tinymce/plugins/link';
import 'tinymce/plugins/lists';
import 'tinymce/plugins/media';
import 'tinymce/plugins/nonbreaking';
import 'tinymce/plugins/searchreplace';
import 'tinymce/plugins/table';
import 'tinymce/plugins/visualblocks';
import 'tinymce/plugins/visualchars';
import 'tinymce/plugins/wordcount';

// TinyMCE translations for webtrees-supported locales.
import 'tinymce-i18n/langs8/ar';
import 'tinymce-i18n/langs8/bg-BG';
import 'tinymce-i18n/langs8/bs';
import 'tinymce-i18n/langs8/ca';
import 'tinymce-i18n/langs8/cs';
import 'tinymce-i18n/langs8/cy';
import 'tinymce-i18n/langs8/da';
import 'tinymce-i18n/langs8/de';
import 'tinymce-i18n/langs8/el';
import 'tinymce-i18n/langs8/es';
import 'tinymce-i18n/langs8/et';
import 'tinymce-i18n/langs8/eu';
import 'tinymce-i18n/langs8/fa';
import 'tinymce-i18n/langs8/fi';
import 'tinymce-i18n/langs8/fr-FR';
import 'tinymce-i18n/langs8/gl';
import 'tinymce-i18n/langs8/he-IL';
import 'tinymce-i18n/langs8/hr';
import 'tinymce-i18n/langs8/hu-HU';
import 'tinymce-i18n/langs8/hy';
import 'tinymce-i18n/langs8/id';
import 'tinymce-i18n/langs8/is-IS';
import 'tinymce-i18n/langs8/it';
import 'tinymce-i18n/langs8/ja';
import 'tinymce-i18n/langs8/ka-GE';
import 'tinymce-i18n/langs8/kk';
import 'tinymce-i18n/langs8/ko-KR';
import 'tinymce-i18n/langs8/lt';
import 'tinymce-i18n/langs8/lv';
import 'tinymce-i18n/langs8/nb-NO';
import 'tinymce-i18n/langs8/ne';
import 'tinymce-i18n/langs8/nl';
import 'tinymce-i18n/langs8/oc';
import 'tinymce-i18n/langs8/pl';
import 'tinymce-i18n/langs8/pt-BR';
import 'tinymce-i18n/langs8/pt-PT';
import 'tinymce-i18n/langs8/ro';
import 'tinymce-i18n/langs8/ru';
import 'tinymce-i18n/langs8/sk';
import 'tinymce-i18n/langs8/sl-SI';
import 'tinymce-i18n/langs8/sr';
import 'tinymce-i18n/langs8/sv-SE';
import 'tinymce-i18n/langs8/ta';
import 'tinymce-i18n/langs8/th-TH';
import 'tinymce-i18n/langs8/tr';
import 'tinymce-i18n/langs8/uk';
import 'tinymce-i18n/langs8/vi';
import 'tinymce-i18n/langs8/zh-CN';
import 'tinymce-i18n/langs8/zh-TW';

window.tinymce = tinymce;
