// Chuông thông báo ở header: danh sách, số chưa đọc, đánh dấu đã đọc và toast realtime.
const bell = document.getElementById('notificationBell');

if (bell) {
    const { account, base, index, readAll } = bell.dataset;
    const part = (role) => bell.querySelector(`[data-role="${role}"]`);
    const badge = part('badge');
    const list = part('list');
    const empty = part('empty');
    const readAllButton = part('read-all');

    let items = [];
    let unread = 0;

    // Chỉ dùng textContent: nội dung có tên người dùng nhập, không được coi là HTML.
    const element = (tag, className, text = '') => {
        const node = document.createElement(tag);
        node.className = className;
        node.textContent = text;
        return node;
    };

    const render = () => {
        badge.textContent = unread > 99 ? '99+' : unread;
        badge.classList.toggle('d-none', unread === 0);
        readAllButton.disabled = unread === 0;
        empty.classList.toggle('d-none', items.length > 0);

        list.replaceChildren(...items.map((item) => {
            const row = element('button', 'dropdown-item text-wrap py-2 border-bottom');
            row.type = 'button';
            row.append(
                element('div', item.read ? 'text-body-secondary' : 'fw-bold', item.message),
                element('div', 'small text-body-secondary', item.time),
            );
            row.addEventListener('click', () => open(item));
            return row;
        }));
    };

    const load = async () => {
        try {
            const { data } = await window.axios.get(index);
            ({ items, unread } = data);
            render();
        } catch {
            // Mất mạng hoặc hết phiên: giữ nguyên nội dung đang hiển thị.
        }
    };

    const open = async (item) => {
        if (!item.read) {
            try {
                const { data } = await window.axios.post(`${index}/${item.id}/read`);
                item.read = true;
                unread = data.unread;
                render();
            } catch {
                // Không đánh dấu được thì vẫn cho mở chứng từ.
            }
        }
        // Thông báo xóa không có đường dẫn: chỉ đánh dấu đã đọc.
        if (item.url) {
            window.location.href = base + item.url;
        }
    };

    const toast = (item) => {
        let container = document.getElementById('notificationToasts');
        if (!container) {
            container = element('div', 'toast-container position-fixed bottom-0 end-0 p-3 wms-toast-container');
            container.id = 'notificationToasts';
            document.body.append(container);
        }

        const node = element('div', 'toast');
        node.setAttribute('role', 'alert');
        node.setAttribute('aria-live', 'assertive');
        node.setAttribute('aria-atomic', 'true');

        const header = element('div', 'toast-header');
        const dot = element('span', 'd-inline-block rounded bg-primary me-2 wms-toast-dot');
        const title = element('strong', 'me-auto', 'Thông báo');
        const time = element('small', 'text-body-secondary', item.time || 'vừa xong');
        const close = element('button', 'btn-close');
        close.type = 'button';
        close.dataset.coreuiDismiss = 'toast';
        close.setAttribute('aria-label', 'Đóng');
        header.append(dot, title, time, close);

        const body = element('button', 'toast-body btn btn-link text-body text-decoration-none text-start w-100', item.message);
        body.type = 'button';
        body.addEventListener('click', () => open(item));

        node.append(header, body);
        container.append(node);

        node.addEventListener('hidden.coreui.toast', () => node.remove());
        window.coreui.Toast.getOrCreateInstance(node, { delay: 6000 }).show();
    };

    readAllButton.addEventListener('click', async () => {
        try {
            await window.axios.post(readAll);
            await load();
        } catch {
            // Giữ nguyên, người dùng có thể bấm lại.
        }
    });

    // Tải lại khi mở menu để vẫn đúng nếu websocket đã rớt.
    bell.addEventListener('show.coreui.dropdown', load);

    window.Echo?.private(`App.Models.Master.Account.${account}`).notification((data) => {
        if (items.some((item) => item.id === data.id)) {
            return;
        }
        const item = { id: data.id, message: data.message, url: data.url, read: false, time: 'vừa xong' };
        items = [item, ...items].slice(0, 10);
        unread += 1;
        render();
        toast(item);
    });

    load();
}
