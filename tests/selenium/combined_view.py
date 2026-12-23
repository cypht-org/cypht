from base import WebTest, USER, PASS, SITE_URL
from runner import test_runner
from selenium.webdriver.support.ui import WebDriverWait

FOLDER = '494e424f58'
ROW_A = 'imap_a_1_' + FOLDER
ROW_B = 'imap_b_1_' + FOLDER

# Two accounts that both answer with a message that has the IMAP UID 1
MOCK_ACCOUNTS = """
    const folder = arguments[0];
    const dates = {a: '2026-01-02 10:00:00', b: '2026-01-01 10:00:00'};
    window.hm_data_sources = () => Object.keys(dates).map(id => ({type: 'imap', id, folder, name: id}));
    Hm_Ajax.request = (config, callback) => {
        const source = config.find(item => item.name === 'imap_server_ids');
        if (!source) {
            return;
        }
        const id = `imap_${source.value}_1_${folder}`;
        const date = `<td class="dates"><input type="hidden" class="arrival" value="${dates[source.value]}"></td>`;
        const row = `<tr class="${id} email" data-uid="1"><td class="subject">${source.value}</td>${date}</tr>`;
        callback({formatted_message_list: {[id]: [row, id]}, pages: 1});
    };
    sessionStorage.clear();
    Hm_Utils.tbody().html('');
"""

class CombinedViewTest(WebTest):

    def __init__(self):
        WebTest.__init__(self)
        self.login(USER, PASS)
        self.wait_with_folder_list()

    def load_combined_view(self):
        self.go(SITE_URL + '?page=message_list&list_path=combined_inbox')
        self.wait_on_class('message_table_body')
        WebDriverWait(self.driver, 60).until(
            lambda d: d.execute_script("return Hm_Ajax.active_reqs === 0")
        )
        self.driver.execute_script(MOCK_ACCOUNTS, FOLDER)

    def refresh(self):
        self.driver.execute_script("return select_imap_folder('combined_inbox', 1, true)")
        return self.driver.execute_script("return Hm_Utils.rows().get().map(row => row.classList[0])")

    def same_uid_in_two_accounts(self):
        assert self.refresh() == [ROW_A, ROW_B]

    def refresh_keeps_rows(self):
        assert self.refresh() == [ROW_A, ROW_B]

    def store_finds_row_of_the_right_account(self):
        rows = self.driver.execute_script("""
            const store = new Hm_MessagesStore('combined_inbox', 1, '', 'arrival');
            return store.load(true).then(() => {
                const previous = store.getPreviousRowForMessage(arguments[0]);
                store.removeRow(arguments[0]);
                return [previous[1], store.rows.map(row => row[1])];
            });
        """, ROW_B)
        assert rows == [ROW_A, [ROW_A]]


if __name__ == '__main__':

    print("COMBINED VIEW TESTS")
    test_runner(CombinedViewTest, [
        'load_combined_view',
        'same_uid_in_two_accounts',
        'refresh_keeps_rows',
        'store_finds_row_of_the_right_account',
    ])
