const storageKey = 'stationery-catalog-data-v1';

const fieldLabels = {
    manufacturer: 'Производитель',
    category: 'Категория',
    color: 'Цвет',
    material: 'Материал',
    packaging: 'Упаковка'
};

const initialData = {
    dictionaries: {
        manufacturer: ['Erich Krause', 'Koh-I-Noor', 'Hatber', 'SvetoCopy', 'Brauberg', 'Milan', 'Attache'],
        category: ['Письменные', 'Бумажные', 'Офисные', 'Рисование'],
        color: ['Синий', 'Черный', 'Красный', 'Белый', 'Не указан'],
        material: ['Пластик', 'Металл', 'Бумага', 'Дерево', 'Резина', 'Не указан'],
        packaging: ['Без упаковки', 'Блистер', 'Коробка', 'Пакет', 'Набор']
    },
    products: [
        {id: 1, name: 'Ручка шариковая', manufacturer: 'Erich Krause', category: 'Письменные', color: 'Синий', material: 'Пластик', packaging: 'Блистер', price: 120, quantity: 45},
        {id: 2, name: 'Карандаш HB', manufacturer: 'Koh-I-Noor', category: 'Письменные', color: 'Черный', material: 'Дерево', packaging: 'Коробка', price: 70, quantity: 60},
        {id: 3, name: 'Тетрадь 48 листов', manufacturer: 'Hatber', category: 'Бумажные', color: 'Синий', material: 'Бумага', packaging: 'Без упаковки', price: 85, quantity: 100},
        {id: 4, name: 'Бумага A4', manufacturer: 'SvetoCopy', category: 'Бумажные', color: 'Белый', material: 'Бумага', packaging: 'Пакет', price: 650, quantity: 25},
        {id: 5, name: 'Степлер №10', manufacturer: 'Brauberg', category: 'Офисные', color: 'Черный', material: 'Металл', packaging: 'Коробка', price: 310, quantity: 15},
        {id: 6, name: 'Ластик белый', manufacturer: 'Milan', category: 'Письменные', color: 'Белый', material: 'Резина', packaging: 'Блистер', price: 95, quantity: 40},
        {id: 7, name: 'Набор маркеров', manufacturer: 'Attache', category: 'Рисование', color: 'Красный', material: 'Пластик', packaging: 'Набор', price: 420, quantity: 18}
    ]
};

let data = loadData();
let shownProducts = data.products;

function loadData() {
    const saved = localStorage.getItem(storageKey);
    if (saved) {
        try {
            return JSON.parse(saved);
        } catch (error) {
            localStorage.removeItem(storageKey);
        }
    }
    return JSON.parse(JSON.stringify(initialData));
}

function saveData() {
    localStorage.setItem(storageKey, JSON.stringify(data));
}

function showMessage(text) {
    const message = document.getElementById('message');
    message.textContent = text;
    message.hidden = false;
}

function makeButton(text, className) {
    const button = document.createElement('button');
    button.type = 'button';
    button.textContent = text;
    button.className = className;
    return button;
}

function renderSelects() {
    const form = document.getElementById('product-form');
    for (const field of Object.keys(fieldLabels)) {
        const select = form.elements[field];
        select.replaceChildren();
        for (const value of data.dictionaries[field]) {
            const option = document.createElement('option');
            option.value = value;
            option.textContent = value;
            select.append(option);
        }
    }
}

function valueIsUsed(field, value) {
    return data.products.some(product => product[field] === value);
}

function renderDictionaries() {
    const grid = document.getElementById('dictionary-grid');
    grid.replaceChildren();

    for (const [field, label] of Object.entries(fieldLabels)) {
        const card = document.createElement('div');
        card.className = 'dictionary-card';

        const title = document.createElement('h3');
        title.textContent = label;
        card.append(title);

        const form = document.createElement('form');
        form.className = 'dictionary-add';
        const input = document.createElement('input');
        input.placeholder = 'Новое значение';
        input.required = true;
        const addButton = document.createElement('button');
        addButton.textContent = 'Добавить';
        form.append(input, addButton);

        form.addEventListener('submit', event => {
            event.preventDefault();
            const value = input.value.trim();
            if (value === '') {
                showMessage('Нельзя добавить пустое значение');
                return;
            }
            if (data.dictionaries[field].some(item => item.toLowerCase() === value.toLowerCase())) {
                showMessage('Такое значение уже есть в справочнике');
                return;
            }
            data.dictionaries[field].push(value);
            saveData();
            input.value = '';
            renderAll();
            showMessage('Значение добавлено в справочник');
        });
        card.append(form);

        const list = document.createElement('ul');
        for (const value of data.dictionaries[field]) {
            const item = document.createElement('li');
            const text = document.createElement('span');
            text.textContent = value;
            const used = valueIsUsed(field, value);
            const deleteButton = makeButton(used ? 'Используется' : 'Удалить', 'small danger');
            deleteButton.disabled = used;
            deleteButton.addEventListener('click', () => {
                if (!confirm('Удалить значение из справочника?')) {
                    return;
                }
                data.dictionaries[field] = data.dictionaries[field].filter(itemValue => itemValue !== value);
                saveData();
                renderAll();
                showMessage('Значение удалено из справочника');
            });
            item.append(text, deleteButton);
            list.append(item);
        }
        card.append(list);
        grid.append(card);
    }
}

function renderProducts(products) {
    shownProducts = products;
    const body = document.getElementById('products-body');
    const tableWrap = document.getElementById('table-wrap');
    const emptyMessage = document.getElementById('empty-message');
    body.replaceChildren();

    tableWrap.hidden = products.length === 0;
    emptyMessage.hidden = products.length !== 0;

    for (const product of products) {
        const row = document.createElement('tr');
        const values = [
            product.id,
            product.name,
            product.manufacturer,
            product.category,
            product.color,
            product.material,
            product.packaging,
            product.price,
            product.quantity
        ];
        for (const value of values) {
            const cell = document.createElement('td');
            cell.textContent = value;
            row.append(cell);
        }

        const actionCell = document.createElement('td');
        const deleteButton = makeButton('Удалить', 'small danger');
        deleteButton.addEventListener('click', () => {
            if (!confirm('Удалить этот товар?')) {
                return;
            }
            data.products = data.products.filter(item => item.id !== product.id);
            saveData();
            renderAll();
            showMessage('Товар удален');
        });
        actionCell.append(deleteButton);
        row.append(actionCell);
        body.append(row);
    }
}

function renderAll() {
    renderSelects();
    renderDictionaries();
    renderProducts(data.products);
}

document.getElementById('product-form').addEventListener('submit', event => {
    event.preventDefault();
    const form = event.currentTarget;
    const name = form.elements.name.value.trim();
    if (name === '') {
        showMessage('Заполните название товара');
        return;
    }
    const nextId = data.products.reduce((max, product) => Math.max(max, product.id), 0) + 1;
    data.products.push({
        id: nextId,
        name: name,
        manufacturer: form.elements.manufacturer.value,
        category: form.elements.category.value,
        color: form.elements.color.value,
        material: form.elements.material.value,
        packaging: form.elements.packaging.value,
        price: Number(form.elements.price.value),
        quantity: Number(form.elements.quantity.value)
    });
    saveData();
    form.reset();
    renderAll();
    showMessage('Товар добавлен');
});

document.getElementById('text-search').addEventListener('submit', event => {
    event.preventDefault();
    const form = event.currentTarget;
    const field = form.elements.field.value;
    const text = form.elements.text.value.trim().toLowerCase();
    renderProducts(data.products.filter(product => String(product[field]).toLowerCase().includes(text)));
});

document.getElementById('number-search').addEventListener('submit', event => {
    event.preventDefault();
    const form = event.currentTarget;
    const field = form.elements.field.value;
    const from = Number(form.elements.from.value);
    const to = Number(form.elements.to.value);
    if (from > to) {
        showMessage('Начало интервала не может быть больше конца');
        return;
    }
    renderProducts(data.products.filter(product => product[field] >= from && product[field] <= to));
});

document.getElementById('show-all').addEventListener('click', () => renderProducts(data.products));

renderAll();
