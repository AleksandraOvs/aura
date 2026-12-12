/**
 * DOM: Сброс статистики импорта
 *
 * Обрабатывает кнопку сброса статистики:
 * - подтверждает действие пользователя;
 * - отправляет AJAX-запрос;
 * - сбрасывает статистику;
 * - перезагружает страницу после успешного выполнения.
 */

document.addEventListener('DOMContentLoaded', () => {

    const resetButton = document.querySelector(
        '#supplier-importer-reset-statistics'
    );

    if (!resetButton) {
        return;
    }

    const message = document.querySelector(
        '#supplier-importer-statistics-message'
    );

    resetButton.addEventListener('click', async () => {

        const confirmed = window.confirm(
            'Вы действительно хотите сбросить всю статистику импорта?'
        );

        if (!confirmed) {
            return;
        }

        resetButton.disabled = true;
        resetButton.textContent = 'Сбрасываем...';

        try {

            const formData = new FormData();

            formData.append(
                'action',
                'supplier_importer_reset_statistics'
            );

            formData.append(
                'nonce',
                supplierImporter.nonce
            );

            const response = await fetch(supplierImporter.ajaxUrl, {
                method: 'POST',
                body: formData
            });

            const responseText = await response.text();

            console.log('=== IMPORT AJAX RAW RESPONSE ===');
            console.log(responseText);

            let data;

            try {
                data = JSON.parse(responseText);
            } catch (error) {
                console.error('=== JSON PARSE ERROR ===');
                console.error(error);
                console.error('RAW RESPONSE:', responseText);

                throw error;
            }

            if (!data.success) {
                throw new Error(
                    data.data?.message ||
                    'Не удалось сбросить статистику.'
                );
            }

            window.location.reload();

        } catch (error) {

            console.error(
                'Ошибка сброса статистики:',
                error
            );

            if (message) {
                message.textContent = error.message;
                message.hidden = false;
            }

            resetButton.disabled = false;
            resetButton.textContent = 'Сбросить статистику';
        }

    });

});
