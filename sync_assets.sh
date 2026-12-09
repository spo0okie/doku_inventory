#!/bin/sh
# Пересборка ассетов плагина из соседнего репозитория ARMS.
# Использование: ./sync_assets.sh [путь_к_arms]   (по умолчанию ../arms)
#
# style.css ГЕНЕРИРУЕТСЯ: файлы ARMS + style.local.css (локальные правила
# и переопределения — редактировать надо его, не style.css).
# JS копируется как есть: tooltipster.bundle.js в ARMS содержит LOCAL PATCH
# (realSize/anti-sausage/skipReposition) — без него qtip_ajax.js не работает.
set -e
ARMS="${1:-../arms}"

[ -d "$ARMS/web" ] || { echo "ARMS не найден в '$ARMS'" >&2; exit 1; }

# Переносит перечисленные простые правила верхнего уровня внутрь карточек.
# Селекторы берём из развёрнутого CSS ARMS; значения при обновлении берутся оттуда же.
card_rules() {
	file=$1
	shift
	echo
	echo "/* ==================== arms:$file (.ttip-card) ==================== */"
	awk -v wanted="$*" '
		BEGIN { count = split(wanted, names); for (i = 1; i <= count; i++) needed[names[i]] = 1 }
		{
			sub(/\r$/, "")
			selector = $0
			sub(/[[:space:]]*\{.*/, "", selector)
			if (selector in needed && index($0, "{")) {
				print ".ttip-card " $0
				found[selector] = 1
				copying = !index($0, "}")
			} else if (copying) {
				print
				if (index($0, "}")) copying = 0
			}
		}
		END {
			for (selector in needed) if (!(selector in found)) {
				print FILENAME ": не найдено правило " selector > "/dev/stderr"
				exit 1
			}
		}
	' "$ARMS/$file"
}

# Если в новой версии ARMS файл или селектор исчез, сохраняем рабочий комплект CSS.
css_tmp=$(mktemp ./style.css.XXXXXX)
trap 'rm -f "$css_tmp"' EXIT
{
	echo "/* style.css СГЕНЕРИРОВАН sync_assets.sh — руками не редактировать!"
	echo "   Локальные правки — в style.local.css, остальное — в репозитории ARMS. */"
	card_rules web/css/custom.css .d-flex .flex-row .flex-column .flex-wrap .gap-2 \
		.m-0 .mb-0 .mb-1 .mb-2 .mb-3 .mb-4 .me-1 .me-2 .me-3 .me-5 .mt-2 .mt-3 .mx-1 .my-2 \
		.p-0 .p-1 .p-2 .pb-0 .pb-3 .pe-0 .pe-1 .pe-3 .pe-4 .pe-5 .ps-3 .pt-2 .px-2 .py-2
	card_rules web/css/arms.css span.unit-status span.mac_address
	card_rules web/css/bootstrap.css .text-monospace
	for f in \
		web/tooltipster/css/tooltipster.bundle.min.css \
		web/tooltipster/css/plugins/tooltipster/sideTip/themes/tooltipster-sideTip-shadow.min.css \
		web/tooltipster/css/tooltip-yellow.css \
		web/css/qtip.css \
		web/css/net-ips.css \
		web/css/state-colors.css \
		web/css/markers.css \
		web/css/tables.css \
		web/css/arm-map.css \
		web/css/arm-passport.css \
		web/css/scans.css \
		web/css/codes.private.css \
		components/assets/ExpandableCardWidgetAsset/css/card.css \
	; do
		echo
		echo "/* ==================== arms:$f ==================== */"
		cat "$ARMS/$f"
	done
	echo
	echo "/* ==================== local: style.local.css ==================== */"
	cat style.local.css
} > "$css_tmp"
chmod 644 "$css_tmp"
mv "$css_tmp" style.css

# Суффикс .min.js — намеренно: js.php DokuWiki прогоняет плагинные скрипты
# через свой компрессор, КРОМЕ *.min.js. Его минификатор может поломать
# нетривиальный код tooltipster, поэтому отдаём файлы как есть, без сжатия.
banner='/* Файл НЕ минифицирован: суффикс .min.js отключает компрессор DokuWiki (см. sync_assets.sh) */'
{ echo "$banner"; cat "$ARMS/web/tooltipster/js/tooltipster.main.js";   } > tooltipster.main.min.js
{ echo "$banner"; cat "$ARMS/web/tooltipster/js/tooltipster.bundle.js"; } > tooltipster.bundle.min.js
cp "$ARMS/web/tooltipster/js/qtip_ajax.js"          qtip_ajax.js
cp "$ARMS/components/assets/ExpandableCardWidgetAsset/js/switch.js" switch.js

echo "OK: style.css собран, js скопирован из $ARMS"
