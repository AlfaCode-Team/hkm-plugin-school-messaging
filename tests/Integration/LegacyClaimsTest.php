<?php

declare(strict_types=1);

namespace Plugins\SchoolMessaging\Tests\Integration;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Plugins\SchoolMessaging\Tests\Support\LegacyMessaging;
use Plugins\SchoolMessaging\Tests\Support\PhpSource;

/**
 * EVERY `file.php:line` THIS PORT CITES, MEASURED AGAINST THE LEGACY.
 *
 * A citation that drifts is worse than none: the next reader believes the
 * reasoning and does not check. The grading port found NINETEEN stale citations
 * this way, each a line number typed from memory. So each citation here is READ
 * and asserted to contain the words the docblock attributes to it.
 *
 * ADD THE CITATION AND ITS ASSERTION TOGETHER.
 */
final class LegacyClaimsTest extends TestCase
{
    protected function setUp(): void
    {
        if (!LegacyMessaging::available()) {
            $this->markTestSkipped('legacy tree not present');
        }
    }

    /** @param array<string, string> $claims "file.php:line" => substring the line must contain */
    private function assertEachLineContains(array $claims): void
    {
        foreach ($claims as $reference => $expected) {
            $at   = (int) strrpos($reference, ':');
            $file = substr($reference, 0, $at);
            $line = (int) substr($reference, $at + 1);

            $actual = LegacyMessaging::line($file, $line);

            $this->assertNotNull($actual, "{$reference} does not resolve to a file and line");
            $this->assertStringContainsString($expected, $actual, $reference);
        }
    }

    #[Test]
    public function every_cited_legacy_file_is_present(): void
    {
        foreach (['send_message.php', 'get_messages.php', 'clear_unread.php', 'get_total_unread.php', 'get_recipients.php',
                  'report.php', 'expense.php', 'unlock.php', 'token.php', '_common.php', '_firestore.php',
                  'notify_message.php', 'chat_users.php', 'chat.php', 'firestore.rules', 'school_pin.php', 'staff_pin.php'] as $file) {
            $this->assertTrue(LegacyMessaging::exists($file), "{$file} is missing from the legacy tree");
        }
    }

    #[Test]
    public function the_messages_table_and_its_marker_are_written_where_the_port_says(): void
    {
        $this->assertEachLineContains([
            'send_message.php:6'   => "isset(\$_SESSION['school_id'])",
            'send_message.php:17'  => "\$receiver_id = \$_POST['receiver_id']",
            'send_message.php:18'  => "trim(\$_POST['message']",
            'send_message.php:20'  => 'if (!$receiver_id || !$message)',
            'send_message.php:29'  => 'INSERT INTO messages',
            'send_message.php:33'  => 'INSERT INTO mssg_meta',
            'get_messages.php:19'  => '$pdo->prepare(',
            'get_messages.php:20'  => 'SELECT sender_id, receiver_id, text_message, created_at',
            'get_messages.php:43'  => "'type' => (\$msg['sender_id'] == \$sender_id",
            'get_total_unread.php:15' => 'COUNT(*) AS total_unread FROM mssg_meta',
            'clear_unread.php:5'   => 'php://input',
            'clear_unread.php:7'   => "\$data['sender_id']",
            'clear_unread.php:19'  => 'DELETE FROM mssg_meta',
        ]);
    }

    #[Test]
    public function the_recipient_list_and_its_reachability_are_where_the_port_says(): void
    {
        $this->assertEachLineContains([
            'get_recipients.php:19'  => 'SELECT id, name, type, email, phone, profile_pic',
            'get_recipients.php:21'  => 'CAST(t.teacher_id AS CHAR)',
            'get_recipients.php:32'  => 'CAST(f.family_id AS CHAR)',
            'get_recipients.php:61'  => 'WHERE t2.school_id = (SELECT school_id FROM teachers WHERE teacher_id = :tid',
            'get_recipients.php:73'  => 'WHERE sc.school_id = (SELECT school_id FROM teachers WHERE teacher_id = :tid2',
            'get_recipients.php:90'  => 'CAST(sc.school_id AS CHAR)',
            'get_recipients.php:118' => 'SELECT sender_id, COUNT(*) AS unread_count',
        ]);
    }

    #[Test]
    public function the_finance_identity_and_its_uids_are_where_the_port_says(): void
    {
        $this->assertEachLineContains([
            '_common.php:54'  => "if (!empty(\$_SESSION['comptable_login'])",
            '_common.php:63'  => "'uid' => 'C_' . \$r['staff_id']",
            '_common.php:67'  => "foreach (['staff_id', 'teacher_id', 'family_id'",
            '_common.php:77'  => "'uid' => 'A_' . \$sid",
            '_common.php:92'  => 'function fc_require_unlocked',
            '_common.php:95'  => 'Autorisation requise',
            '_common.php:123' => '/**',
            '_common.php:109' => "'uid' => 'A_' . \$me['school_id']",
            '_common.php:112' => 'SELECT staff_id, full_name FROM staff',
            '_common.php:115' => 'ORDER BY id DESC LIMIT 1',
        ]);
    }

    #[Test]
    public function the_report_table_is_created_by_php_and_its_columns_are_where_the_port_says(): void
    {
        $this->assertEachLineContains([
            '_common.php:142' => 'static $done',
            '_common.php:144' => 'CREATE TABLE IF NOT EXISTS `finance_chat_reports`',
            '_common.php:159' => 'ENGINE=InnoDB',
            '_common.php:166' => "preg_match('/^FR[0-9a-f]{20}\$/'",
            '_common.php:168' => 'WHERE report_id = :r AND school_id = :sid',
            '_common.php:176' => 'function fc_fr_date',
            '_common.php:182' => '}',
        ]);
    }

    #[Test]
    public function the_report_figures_and_period_are_where_the_port_says(): void
    {
        $this->assertEachLineContains([
            'report.php:7'   => 'IMMUTABLE snapshot',
            'report.php:14'  => 'exp_treasury()',
            'report.php:36'  => 'Rapport introuvable.',
            'report.php:37'  => 'Totals only',
            'report.php:38'  => 'array_diff_key',
            'report.php:45'  => 'Seul le comptable peut générer un rapport.',
            'report.php:47'  => "\$mode = (string) (\$_POST['mode']",
            'report.php:51'  => 'CURDATE()',
            'report.php:69'  => '> 366',
            'report.php:74'  => '$pdo->prepare(',
            'report.php:92'  => 'round((float) $r[\'usd\'], 2)',
            'report.php:103' => "SHOW COLUMNS FROM salaries LIKE 'remboursement'",
            'report.php:117' => 'round((float) $r[\'net\'], 2)',
            'report.php:127' => 'exp_approved_sql',
            'report.php:176' => '$spentNet = round(',
            'report.php:188' => '$monthsFr = [',
            'report.php:194' => '][$mode]',
            'report.php:203' => "random_bytes(10)",
        ]);
    }

    #[Test]
    public function the_dépense_card_is_where_the_port_says(): void
    {
        $this->assertEachLineContains([
            'expense.php:21' => 'preg_match(\'/^EXP[0-9A-F]{12}$/\'',
            'expense.php:25' => '$q = $pdo->prepare(',
            'expense.php:45' => 'Dépense introuvable ou supprimée.',
            'expense.php:48' => "fc_json(['ok' => true, 'expense' => [",
            'expense.php:68' => ']]);',
        ]);
    }

    #[Test]
    public function the_pin_gate_is_where_the_port_says(): void
    {
        $this->assertEachLineContains([
            'unlock.php:23' => 'const FC_PIN_TRIES = 5;',
            'unlock.php:24' => 'const FC_PIN_LOCK_S = 300;',
            'unlock.php:29' => 'Accès réservé au comptable et à la Direction.',
            'unlock.php:31' => "\$_SESSION['fc_pin_fail']",
            'unlock.php:32' => "\$fail['until'] > time()",
            'unlock.php:34' => "Trop d'essais incorrects.",
            'unlock.php:38' => 'elimu_is_valid_pin($pin)',
            'unlock.php:45' => 'SELECT pass FROM staff',
            'unlock.php:48' => 'hash_equals(elimu_effective_pin($pass), $pin)',
            'unlock.php:56' => 'if ($ok) {',
            'unlock.php:58' => "\$_SESSION['fc_unlock']",
            'unlock.php:62' => "\$n = (int) \$fail['n'] + 1;",
            'unlock.php:63' => 'if ($n >= FC_PIN_TRIES) {',
            'unlock.php:65' => 'réessayez dans',
            'unlock.php:67' => "\$_SESSION['fc_pin_fail'] = ['n' => \$n",
            'unlock.php:68' => "'Code PIN incorrect.'",
        ]);
    }

    #[Test]
    public function the_default_pins_and_the_pin_shape_are_where_the_port_says(): void
    {
        $this->assertEachLineContains([
            'school_pin.php:80' => 'function elimu_school_pin_verify',
            'school_pin.php:98' => 'ELIMU_DEFAULT_SCHOOL_PIN',
            'staff_pin.php:38'  => 'ELIMU_DEFAULT_STAFF_PIN',
            'staff_pin.php:47'  => 'function elimu_is_valid_pin',
            'staff_pin.php:49'  => 'strlen($pin) === 5',
        ]);
    }

    #[Test]
    public function the_same_origin_token_and_its_claims_are_where_the_port_says(): void
    {
        $this->assertEachLineContains([
            'token.php:17' => 'Same-origin only',
            'token.php:24' => '$me = fc_identity($pdo);',
            'token.php:25' => 'Accès réservé au comptable et à la Direction.',
            'token.php:31' => '$payload = [',
            'token.php:38' => "'claims' => ['role' => \$me['role'], 'school_id'",
            'token.php:42' => 'openssl_sign(',
            'token.php:48' => 'configuration Firebase manquante',
            'token.php:51' => '$peer = fc_peer($pdo, $me);',
        ]);
    }

    #[Test]
    public function the_firestore_gateway_is_where_the_port_says(): void
    {
        $this->assertEachLineContains([
            '_firestore.php:17'  => "Never in the caller's way",
            '_firestore.php:27'  => 'function fc_expense_doc_id',
            '_firestore.php:33'  => 'function fc_fs_after_response',
            '_firestore.php:52'  => 'sys_get_temp_dir()',
            '_firestore.php:54'  => 'is_array($c)',
            '_firestore.php:67'  => 'file_put_contents',
            '_firestore.php:80'  => 'cacert.pem',
            '_firestore.php:105' => 'function fc_post_expense_request',
            '_firestore.php:122' => "if (\$code !== 200) error_log",
            '_firestore.php:133' => "in_array(\$status, ['approved', 'declined'], true)",
            '_firestore.php:144' => 'FAILED_PRECONDITION',
            '_firestore.php:145' => 'if ($code !== 200 && $code !== 404 && $code !== 400)',
        ]);
    }

    #[Test]
    public function the_push_hook_and_its_preview_are_where_the_port_says(): void
    {
        $this->assertEachLineContains([
            'notify_message.php:40'  => "if (!empty(\$_SESSION['teacher_id']))",
            'notify_message.php:57'  => '$receiverId     = trim(',
            'notify_message.php:64'  => "strncmp(\$receiverId, 'P_', 2)",
            'notify_message.php:67'  => "G_PARENTS_",
            'notify_message.php:79'  => "strncmp(\$receiverId, 'A_', 2)",
            'notify_message.php:99'  => "\$preview = trim((string) (\$body['text']",
            'notify_message.php:100' => 'AdminNotifier.php',
            'notify_message.php:140' => 'catch (Throwable $e)',
            'notify_message.php:141' => "error_log('[Elimu][notify][message] '",
        ]);
    }

    #[Test]
    public function the_directory_identities_are_where_the_port_says(): void
    {
        $this->assertEachLineContains([
            'chat_users.php:22' => "if (!empty(\$_SESSION['school_id'])",
            'chat_users.php:25' => '$userId   = "A_" . $schoolId;',
            'chat_users.php:33' => '$userId    = "T_" . $teacherId;',
            'chat_users.php:35' => "FROM teachers WHERE teacher_id = ? AND status IN ('Pending','Active')",
            'chat_users.php:49' => '$userId   = "P_" . $familyId;',
            'chat_users.php:52' => "FROM families WHERE family_id = ? AND status = 'active'",
            'chat_users.php:97' => 'FROM approvals',
            'chat_users.php:153' => 'if ($userType === "parent") {',
        ]);
    }

    #[Test]
    public function the_firebase_rules_are_where_the_port_says(): void
    {
        $this->assertEachLineContains([
            'firestore.rules:10'  => 'allow ... if true',
            'firestore.rules:24'  => 'match /conversations/{conversationId}',
            'firestore.rules:52'  => 'request.auth.token.fc == 1',
            'firestore.rules:25'  => 'allow read, write: if true;',
            'firestore.rules:33'  => 'match /groups/{groupId}',
            'firestore.rules:45'  => 'match /users/{userId}',
            'firestore.rules:104' => 'request.resource.data.text.size() <= 4000',
        ]);
    }

    #[Test]
    public function the_chat_client_writes_its_own_messages_and_its_conversation_id_is_where_the_port_says(): void
    {
        $this->assertEachLineContains([
            'chat.php:516' => 'function getConversationId(a,b){ return [a,b].sort().join("__"); }',
            'chat.php:696' => 'async function sendMessage(conversationId, senderId, receiverId, type, payload, isGroup=false){',
            'chat.php:720' => 'fetch("notify-message",{',
        ]);
    }

    #[Test]
    public function the_citations_in_the_documents_are_where_they_say(): void
    {
        // The four documents cite these lines. Each is read and asserted here, so a
        // number typed into PORT.md or CHANGELOG.md is checked like one typed in code.
        $this->assertEachLineContains([
            'get_messages.php:10'        => "\$_GET['user_id']",
            'unlock.php:57'              => "unset(\$_SESSION['fc_pin_fail'])",
            '_firestore.php:24'          => 'require_once dirname(__DIR__)',
            '_firestore.php:131'         => 'function fc_mark_expense_decided',
            'report.php:95'              => '$byMotif[$motif]',
            'report.php:140'             => '$byCat[$cat]',
            'report.php:177'             => 'round($collected, 2)',
            'message_phone.php:273'      => '${user.name}',
            'message_phone.php:274'      => 'user.online',
            'get_recipients.php:157'     => 'elimu_avatar_src',
            'chat_users.php:46'          => "elseif (!empty(\$_SESSION['family_id']))",
            'message.php:384'            => 'div.innerHTML',
            'message.php:391'            => 'recipient-name',
            'message.php:451'            => '${name}',
            'chat.php:696'               => 'async function sendMessage(',
            'chat.php:831'               => 'function listenMessages(',
            'chat.php:1003'              => 'seen:true',
            'report_pdf.php:15'          => "require_once __DIR__ . '/_common.php'",
            'test.php:4'                 => '$family_id = ',
            '_common.php:72'             => 'try {',
            'firestore.rules:50'         => 'function fcMember(',
            'get_recipients.php:21'      => 'CAST(t.teacher_id AS CHAR)',
            'get_recipients.php:32'      => 'CAST(f.family_id AS CHAR)',
            'get_recipients.php:61'      => 'WHERE t2.school_id',
            'get_recipients.php:73'      => 'WHERE sc.school_id',
            'get_recipients.php:90'      => 'CAST(sc.school_id AS CHAR)',
            'get_recipients.php:118'     => 'SELECT sender_id, COUNT(*)',
        ]);
    }

    #[Test]
    public function every_citation_in_the_source_is_one_this_suite_asserts(): void
    {
        // A citation in a docblock that no assertion here reads is a claim nobody
        // checks. Every full `name.php:NN` the source quotes must be a key below.
        $asserted = [];
        preg_match_all("/'([A-Za-z_.]+\\.(?:php|rules)):(\\d+)'\\s*=>/", (string) file_get_contents(__FILE__), $keys, PREG_SET_ORDER);

        foreach ($keys as $k) {
            $asserted[$k[1] . ':' . $k[2]] = true;
        }

        $root = dirname(__DIR__, 2);
        $cited = [];

        // The documents are read too: a citation in PORT.md that no assertion checks
        // is a claim nobody verifies.
        $documents = [$root . '/README.md', $root . '/CLAUDE.md', $root . '/CHANGELOG.md', $root . '/docs/PORT.md'];

        foreach ([...PhpSource::files(), ...PhpSource::migrations(), ...$documents] as $file) {
            preg_match_all('/([A-Za-z_]+\\.(?:php|rules)):(\\d+)/', (string) file_get_contents($file), $found, PREG_SET_ORDER);

            foreach ($found as $f) {
                $cited[$f[1] . ':' . $f[2]] = PhpSource::label($file);
            }
        }

        $this->assertNotEmpty($cited, 'the sweep found no citation at all: it has stopped measuring');

        $unread = [];

        foreach ($cited as $reference => $where) {
            if (!isset($asserted[$reference])) {
                $unread[] = "{$where} cites {$reference}";
            }
        }

        $this->assertSame([], $unread, 'citations no assertion reads');
    }

    #[Test]
    public function the_citations_that_say_no_such_line_exists_are_not_citations(): void
    {
        // A line past the end of a file resolves to null, and a citation that resolves
        // to null fails above — this pins that the helper itself does not invent lines.
        $this->assertNull(LegacyMessaging::line('unlock.php', 100000));
    }
}
