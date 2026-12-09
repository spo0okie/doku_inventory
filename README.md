Плагин inventory для DokuWiki
=============================

Плагин вставляет в статьи DokuWiki ссылки на объекты ARMS, списки и сведения
об обслуживании сервисов. Репозиторий: https://github.com/spo0okie/doku_inventory

Вставка в статью
----------------

Укажите тип и идентификатор объекта, например `{{inventory:comp:42}}`. Плагин
возьмёт имя из ARMS. Чтобы задать собственную подпись, добавьте её после
вертикальной черты: `{{inventory:comp:42|Основная БД}}`.

Типы объектов и примеры
-----------------------

| Объект ARMS | Тип в разметке | Что указать | Пример вставки |
|---|---|---|---|
| Компьютер (ОС) | `comp`, `os` | ID или имя хоста | `{{inventory:comp:42}}`, `{{inventory:os:srv-db01}}` |
| IP-адрес | `ip`, `ips` | Сам адрес | `{{inventory:ip:192.0.2.10}}` |
| IP-сеть | `net`, `network` | Адрес сети с длиной префикса | `{{inventory:net:192.0.2.0/24}}` |
| Телефонный номер | `org-phones`, `org-phone` | Числовой ID записи в ARMS | `{{inventory:org-phones:17}}` |
| Сегменты инфраструктуры | `segment`, `segments` | Пустое поле ID и метод `list`. Выводится список всех сегментов | `{{inventory:segments::list}}` |
| Сервис | `service` | ID сервиса | `{{inventory:service:15}}` |
| Пользователь | `user` | ID, логин или полное имя с пробелами | `{{inventory:user:ivanov}}`, `{{inventory:user:Иванов Иван Иванович}}` |
| Оборудование | `tech`, `techs` | Строка из цифр означает ID. Для остальных значений ARMS ищет точное совпадение сначала по инвентарному номеру, затем по hostname | `{{inventory:tech:301}}`, `{{inventory:tech:INV-0042}}`, `{{inventory:techs:sw-core-01}}` |
| Модель оборудования | `tech_model` | ID или пара `производитель/модель` | `{{inventory:tech_model:Dell/PowerEdge R740}}` |
| Требование по обслуживанию | `maintenance_req`, `maintenance_reqs` | ID или название требования. Пустое поле выводит список | `{{inventory:maintenance_req:8}}`, `{{inventory:maintenance_reqs:}}` |

Для телефонных номеров используйте `org-phones` со стандартным контроллером
ARMS. При записи `org-phone` плагин обращается к одноимённому маршруту
`/org-phone/item`, который должен существовать на вашем сервере.

Двоеточие разделяет поля вставки. Поэтому адреса IPv6 в обычной записи
с двоеточиями текущий синтаксис не поддерживает.

Карточки сервиса
----------------

После ID сервиса можно указать, какие сведения вывести в статье.

- `{{inventory:service:15:item}}` — ссылка на сервис, как и `{{inventory:service:15}}`.
- `{{inventory:service:15:support}}` — ответственные и сотрудники поддержки сервиса.
- `{{inventory:service:15:maintenance-reqs}}` — требования по обслуживанию сервиса.
  Плагин также принимает `{{inventory:service:15:maintenance-req}}`.

Узлы и подписи связей Mermaid
-----------------------------

В блок-схеме Mermaid объект можно указать как подпись узла целиком, в кавычках.

    <mermaid>
    flowchart LR
        db["{{inventory:comp:42}}"] --> help["[[:infra:db|Инструкция]]"]
    </mermaid>

Имя берётся из ARMS при открытии статьи. Клик по фигуре открывает карточку,
наведение показывает обычную подсказку inventory. Подпись можно переопределить:
`db["{{inventory:comp:42|Основная БД}}"]`. Поддерживаются ссылки на отдельные
объекты. Для чтения ссылки из HTML карточки требуется расширение PHP DOM.
Готовый HTML статьи с такими узлами пересчитывается при открытии, чтобы Mermaid
сразу учитывал актуальную длину подписи. Зафиксированная схема остаётся снимком.

Чтобы поместить ссылку на сеть в подпись стрелки, укажите вставку целиком между
двумя вертикальными чертами. Клик по подписи открывает карточку сети, наведение
показывает её подсказку.

    MT0["{{inventory:tech:DR1-DST}}"] <-->|{{inventory:net:10.6.46.32/30}}| WI["{{inventory:comp:w-ingress}}"]

Для собственного текста используйте `A -->|{{inventory:net:10.6.46.32/30|Туннель 1}}| B`.
Для ссылок на стрелках нужна версия Mermaid с поддержкой идентификаторов рёбер
(`id@-->`). Плагин подставляет идентификатор автоматически.

Фигуры draw.io
--------------

1. В редакторе draw.io дважды щёлкните фигуру и введите в её подпись
   `{{inventory:comp:42}}` или `{{inventory:tech:ДСТ-МРШ-0001}}`. Сохраните схему.
2. Вставьте её в статью в интерактивном режиме, например
   `{{drawio>infra:network.png?interactive}}`. Если в настройках плагина drawio
   уже включён режим `interactive` по умолчанию, параметр можно опустить.
3. Откройте статью. Фигура покажет имя из ARMS. Клик по фигуре открывает карточку,
   наведение на фигуру или подпись показывает ту же подсказку, что и в статье.

Шаблон занимает всю подпись. Для фиксированного текста используйте
`{{inventory:comp:42|Сервер БД}}`. При следующем открытии статьи имя объекта
загружается заново. В редакторе draw.io в подписи сохраняется исходный шаблон.

Требуется версия плагина DokuWiki `drawio` с поддержкой `?interactive`
и расширение PHP DOM. Просмотрщик загружает исходный файл `.drawio`.
Для старой схемы, у которой сохранилась только картинка, откройте её в редакторе
и сохраните ещё раз, чтобы плагин создал исходный файл.

Стили тултипов и обновление из ARMS
----------------------------------

Плагин получает CSS по адресу `<inventory_url>/wiki/tooltip-css`. Для первого
включения обновите плагин и ARMS до версии с этим маршрутом. Сервер DokuWiki
использует те же настройки подключения, что и для HTML карточек. Браузер
получает CSS с адреса вики и кэширует его на пять минут. После истечения
этого срока открытие или перезагрузка статьи подтянет изменения из ARMS.

ARMS берёт правила из текущих наборов CSS приложения, Tooltipster и виджета
раскрывающейся карточки. Стили приложения действуют внутри вставок inventory
и всплывающих карточек. Изображения и шрифты, указанные в CSS, сохраняют адреса
на сервере ARMS.

Пока CSS загружается, при ошибке ARMS и в браузерах без поддержки `@scope`
используется встроенный `tooltip-fallback.css`. Скрипт `./sync_assets.sh ../arms`
нужен разработчику для обновления этой резервной копии и JavaScript Tooltipster.

If you install this plugin manually, make sure it is installed in
lib/plugins/inventory/ - if the folder is called different it
will not work!

Please refer to http://www.dokuwiki.org/plugins for additional info
on how to install plugins in DokuWiki.

----
Copyright (C) Alexander Reviakin <reviakin@gmail.com>

This program is free software; you can redistribute it and/or modify
it under the terms of the GNU General Public License as published by
the Free Software Foundation; version 2 of the License

This program is distributed in the hope that it will be useful,
but WITHOUT ANY WARRANTY; without even the implied warranty of
MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
GNU General Public License for more details.

See the LICENSING file for details
