const form = document.querySelector('#form');
const subject = document.querySelector('#subject');
const task = document.querySelector('#task');
const deadline = document.querySelector('#deadline');
const saveButton = document.querySelector('#submit');
const cancel = document.querySelector('#cancel');
const list = document.querySelector('#list');
const empty = document.querySelector('#empty');
const error = document.querySelector('#error');
const template = document.querySelector('#row');
let editing = null;

async function request(method, id, data) {
    const url = id ? 'api.php?id=' + id : 'api.php';
    const response = await fetch(url, {
        method,
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(data)
    });
    const result = await response.json();
    if (!response.ok) {
        throw new Error(result.error);
    }
    return result;
}

function resetForm() {
    editing = null;
    form.reset();
    saveButton.textContent = 'Добавить';
    cancel.hidden = true;
    error.textContent = '';
}

function createRow(item) {
    const row = template.content.firstElementChild.cloneNode(true);
    row.querySelector('strong').textContent = item.subject;
    row.querySelector('.description').textContent = item.task;
    const date = row.querySelector('time');
    date.dateTime = item.deadline;
    date.textContent = item.deadline.split('-').reverse().join('.');

    const checkbox = row.querySelector('input');
    checkbox.checked = Boolean(item.done);
    row.classList.toggle('done', checkbox.checked);
    checkbox.onchange = async () => {
        const updated = { ...item, done: Number(checkbox.checked) };
        if (!await change('PUT', item.id, updated)) {
            checkbox.checked = Boolean(item.done);
        }
    };

    row.querySelector('.edit').onclick = () => {
        editing = item;
        subject.value = item.subject;
        task.value = item.task;
        deadline.value = item.deadline;
        saveButton.textContent = 'Сохранить';
        cancel.hidden = false;
        error.textContent = '';
        subject.focus();
    };

    row.querySelector('.delete').onclick = () => {
        if (confirm('Удалить задание по предмету «' + item.subject + '»?')) {
            change('DELETE', item.id);
        }
    };
    return row;
}

async function loadList() {
    try {
        const items = await request('GET');
        list.replaceChildren(...items.map(createRow));
        empty.textContent = 'Заданий пока нет.';
        empty.hidden = items.length > 0;
    } catch {
        empty.hidden = false;
        empty.textContent = 'Не удалось загрузить список. Обновите страницу.';
    }
}

async function change(method, id, data) {
    error.textContent = '';
    form.inert = true;
    list.inert = true;
    try {
        await request(method, id, data);
        if (method === 'DELETE' && editing?.id === id) {
            resetForm();
        } else if (editing && editing.id === id) {
            editing.done = data.done;
        }
        await loadList();
        return true;
    } catch (e) {
        error.textContent = e.message || 'Ошибка соединения с сервером.';
        return false;
    } finally {
        form.inert = false;
        list.inert = false;
    }
}

form.onsubmit = async (event) => {
    event.preventDefault();
    const data = {
        subject: subject.value.trim(),
        task: task.value.trim(),
        deadline: deadline.value,
        done: editing?.done ?? 0
    };
    if (!data.subject || !data.task) {
        error.textContent = 'Заполните предмет и задание.';
        return;
    }
    if (await change(editing ? 'PUT' : 'POST', editing?.id, data)) {
        resetForm();
    }
};

cancel.onclick = resetForm;
loadList();

