<?php

declare(strict_types=1);

namespace Plugins\SchoolMessaging\Tests\Integration;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Plugins\SchoolMessaging\Tests\Support\PhpSource;

/**
 * THE INVARIANTS, MEASURED OVER THE SOURCE.
 *
 * Every sweep runs over {@see PhpSource::codeOf()}: the file with every comment
 * and docblock replaced by a space. Every docblock here quotes the legacy it
 * replaces, including its column names and its SQL, so a sweep over raw bytes
 * fails on the documentation it exists to encourage.
 */
final class GuardrailsTest extends TestCase
{
    /** @return list<string> */
    private static function persistence(): array
    {
        return glob(dirname(__DIR__, 2) . '/Infrastructure/Persistence/*.php') ?: [];
    }

    /** @return list<string> */
    private static function domain(): array
    {
        return array_values(array_filter(PhpSource::files(), static fn (string $f): bool => str_contains($f, '/Domain/')));
    }

    /** @return list<string> the code of every source file, keyed by path */
    private static function codes(): array
    {
        $out = [];

        foreach (PhpSource::files() as $file) {
            $out[$file] = PhpSource::codeOf($file);
        }

        return $out;
    }

    // ──────────────────────────────────────────────────────────────────────
    // ONE SCHOOL PER DATABASE
    // ──────────────────────────────────────────────────────────────────────

    #[Test]
    public function no_tenant_column_or_scope_is_named_anywhere(): void
    {
        // One school per DATABASE. A `school_id` column is a filter somebody can
        // forget — the legacy forgets it, in `finance_chat_reports` filters and in
        // the `messages` joins, whenever it is careless.
        foreach ([...PhpSource::files(), ...PhpSource::migrations()] as $file) {
            $code = PhpSource::codeOf($file);

            foreach (['tenant_id', 'SchoolScope', 'site_id'] as $forbidden) {
                $this->assertStringNotContainsString($forbidden, $code, PhpSource::label($file) . " names {$forbidden}");
            }
        }
    }

    #[Test]
    public function school_id_is_spelled_once_and_only_as_the_firebase_claim(): void
    {
        // The ONE exception, named. The Firestore rules read `request.auth.token.school_id`
        // (firebase/firestore.rules:52-54). It is a claim, not a column, and no query
        // in this module filters on it. Any second spelling fails here.
        $found = [];

        foreach (PhpSource::files() as $file) {
            $code = PhpSource::codeOf($file);

            if (preg_match_all("/'school_id'/", $code, $m) > 0) {
                $found[PhpSource::label($file)] = count($m[0]);
            }

            $this->assertStringNotContainsString('school_id', str_replace("'school_id'", '', $code), PhpSource::label($file));
        }

        $this->assertSame(['Infrastructure/Gateways/FirestoreChatGateway.php' => 1], $found);
    }

    #[Test]
    public function no_migration_names_a_school_column(): void
    {
        foreach (PhpSource::migrations() as $file) {
            $this->assertStringNotContainsString('school_id', PhpSource::codeOf($file), PhpSource::label($file));
        }
    }

    // ──────────────────────────────────────────────────────────────────────
    // THE REQUEST, THE ENVIRONMENT, THE SESSION
    // ──────────────────────────────────────────────────────────────────────

    #[Test]
    public function nothing_reads_a_superglobal(): void
    {
        // The legacy's identity is `$_SESSION`, and its clear_unread endpoint takes
        // the reader from `php://input`. The kernel's Identity is the only source.
        foreach (PhpSource::files() as $file) {
            $this->assertDoesNotMatchRegularExpression(
                '/\$_(?:SESSION|GET|POST|REQUEST|COOKIE|SERVER|FILES|ENV)\b/',
                PhpSource::codeOf($file),
                PhpSource::label($file),
            );
        }
    }

    #[Test]
    public function no_environment_variable_is_read(): void
    {
        foreach (PhpSource::files() as $file) {
            $this->assertDoesNotMatchRegularExpression(
                '/\b(?:getenv|env)\s*\(/',
                PhpSource::codeOf($file),
                PhpSource::label($file),
            );
        }

        $manifest = json_decode((string) file_get_contents(dirname(__DIR__, 2) . '/module.json'), true, flags: JSON_THROW_ON_ERROR);

        $this->assertSame([], $manifest['config'], 'module.json declares config this module does not read');
    }

    // ──────────────────────────────────────────────────────────────────────
    // THE SQL
    // ──────────────────────────────────────────────────────────────────────

    #[Test]
    public function no_select_star_anywhere(): void
    {
        foreach (PhpSource::files() as $file) {
            $this->assertStringNotContainsString('SELECT *', PhpSource::codeOf($file), PhpSource::label($file));
        }
    }

    #[Test]
    public function no_sql_string_interpolates_a_variable(): void
    {
        // TOKENISED, NOT REGEXED. Only a double-quoted string or a heredoc can
        // interpolate; a single-quoted one provably cannot. So the sweep finds the
        // interpolating literals and looks at those. (A regex for "SQL keyword then
        // a `$`" matched `… and $c` in the grading port, and failed twice.)
        foreach (PhpSource::files() as $file) {
            foreach (self::interpolatedStrings($file) as $literal) {
                $this->assertDoesNotMatchRegularExpression(
                    '/\b(?:SELECT|INSERT|UPDATE|DELETE|WHERE|VALUES|SET|FROM|JOIN|ORDER BY|GROUP BY|HAVING|LIMIT)\b/i',
                    $literal,
                    PhpSource::label($file) . ": interpolated SQL «{$literal}»",
                );
            }
        }
    }

    #[Test]
    public function every_interpolated_limit_is_cast_and_clamped(): void
    {
        // PDO refuses a LIMIT placeholder with emulation off, so the LIMIT is
        // concatenated. A concatenated LIMIT is safe only if its value is an int
        // that was clamped on the way in.
        $seen = 0;

        foreach (PhpSource::files() as $file) {
            $code = PhpSource::codeOf($file);

            if (!preg_match_all('/LIMIT \'\s*\.\s*(\$[a-zA-Z]+)/', $code, $matches)) {
                continue;
            }

            foreach ($matches[1] as $variable) {
                $seen++;
                $name = ltrim($variable, '$');

                $this->assertMatchesRegularExpression(
                    '/\$' . preg_quote($name, '/') . '\s*=\s*(?:max|min)\(/',
                    $code,
                    PhpSource::label($file) . ": \${$name} reaches a LIMIT unclamped",
                );
            }
        }

        $this->assertGreaterThan(0, $seen, 'the sweep found no LIMIT at all: it has stopped measuring');
    }

    #[Test]
    public function nothing_deletes_a_message_or_rewrites_a_report(): void
    {
        // A message is a record the school keeps. A report is what the Direction read.
        // The only DELETE in this module is the unread marker, which is a counter.
        foreach (PhpSource::files() as $file) {
            $code = PhpSource::codeOf($file);

            $this->assertDoesNotMatchRegularExpression('/DELETE\s+FROM\s+messages\b/i', $code, PhpSource::label($file));
            $this->assertDoesNotMatchRegularExpression('/UPDATE\s+messages\b/i', $code, PhpSource::label($file));
            $this->assertDoesNotMatchRegularExpression('/\b(?:UPDATE|DELETE)\b[^;]*finance_chat_reports/i', $code, PhpSource::label($file));
        }

        $reports = PhpSource::codeOf(dirname(__DIR__, 2) . '/Infrastructure/Persistence/ReportRepository.php');
        $this->assertDoesNotMatchRegularExpression('/\b(?:update|delete|upsert)\b/i', $reports, 'the snapshot repository has no way to change a snapshot');
    }

    // ──────────────────────────────────────────────────────────────────────
    // MONEY, TIME
    // ──────────────────────────────────────────────────────────────────────

    #[Test]
    public function money_is_an_integer_and_never_a_float_in_the_domain_the_services_and_the_repositories(): void
    {
        $files = [...self::domain(), ...PhpSource::files()];

        foreach ($files as $file) {
            if (!preg_match('#/(Domain|Application|Infrastructure/Persistence)/#', $file)) {
                continue;
            }

            $code = PhpSource::codeOf($file);

            $this->assertDoesNotMatchRegularExpression('/\bfloat\b|\(float\)/', $code, PhpSource::label($file));
        }
    }

    #[Test]
    public function the_clock_is_injected_and_never_the_databases_nor_the_machines(): void
    {
        // A date the database computes runs on school time while PHP runs on UTC, and
        // the frozen clock could not move it. So none of these appears in any source.
        $forbidden = [
            '/(?<![\w>])NOW\s*\(/',
            '/\bCURRENT_TIMESTAMP\b/i',
            '/\bCURDATE\s*\(/i',
            '/\bSYSDATE\b/i',
            '/\buseCurrent\b/',
            '/\'now\'/',
            '/(?<![\w>])time\s*\(\s*\)/',
            '/new\s+\\\\?DateTime(?:Immutable)?\s*\(\s*\)/',
        ];

        foreach ([...PhpSource::files(), ...PhpSource::migrations()] as $file) {
            $code = PhpSource::codeOf($file);

            foreach ($forbidden as $pattern) {
                $this->assertDoesNotMatchRegularExpression($pattern, $code, PhpSource::label($file));
            }
        }
    }

    // ──────────────────────────────────────────────────────────────────────
    // THE LAYERS
    // ──────────────────────────────────────────────────────────────────────

    #[Test]
    public function the_domain_imports_only_its_own_namespace_and_two_published_enums(): void
    {
        // Party (the four parties, as the chat addresses them) and ReportMode (the
        // four periods) are published enums in API/. Nothing else crosses the line.
        $allowed = [
            'Plugins\\SchoolMessaging\\Domain\\',
            'Plugins\\SchoolMessaging\\API\\Enums\\Party',
            'Plugins\\SchoolMessaging\\API\\Enums\\ReportMode',
        ];

        foreach (self::domain() as $file) {
            preg_match_all('/^use\s+([^;]+);/m', PhpSource::codeOf($file), $uses);

            foreach ($uses[1] as $import) {
                $ok = false;

                foreach ($allowed as $prefix) {
                    if (str_starts_with(trim($import), $prefix)) {
                        $ok = true;
                    }
                }

                $this->assertTrue($ok, PhpSource::label($file) . " imports {$import}");
            }
        }
    }

    #[Test]
    public function no_request_or_response_is_seen_below_the_controller(): void
    {
        foreach (PhpSource::files() as $file) {
            if (str_contains($file, '/Infrastructure/Http/')) {
                continue;
            }

            $code = PhpSource::codeOf($file);

            $this->assertDoesNotMatchRegularExpression(
                '/\\\\Kernel\\\\Http\\\\(?:Request|Response)\b/',
                $code,
                PhpSource::label($file) . ' names a kernel HTTP type below the controller',
            );
        }
    }

    #[Test]
    public function a_controller_names_the_contract_its_dtos_and_its_refusal_and_nothing_else(): void
    {
        $allowed = [
            'AlfacodeTeam\\PhpServicePlatform\\Kernel\\Http\\Request',
            'AlfacodeTeam\\PhpServicePlatform\\Kernel\\Http\\Response',
            'Plugins\\SchoolMessaging\\API\\',
            // The Pageflow controllers render through this one class, as the bulletin
            // and attendance plugins do. Exactly this class, not the namespace.
            'Plugins\\Pageflow\\Http\\PageflowResponder',
            // The Pageflow flow controller builds its props here, so the props are testable
            // without Pageflow. Still exactly one class, and it asks only the contract.
            'Plugins\\SchoolMessaging\\Infrastructure\\Http\\Pages\\MessagingPageProps',
        ];

        foreach (glob(dirname(__DIR__, 2) . '/Infrastructure/Http/Controllers/*.php') ?: [] as $file) {
            preg_match_all('/^use\s+([^;]+);/m', PhpSource::codeOf($file), $uses);

            foreach ($uses[1] as $import) {
                $ok = false;

                foreach ($allowed as $prefix) {
                    if (str_starts_with(trim($import), $prefix)) {
                        $ok = true;
                    }
                }

                $this->assertTrue($ok, PhpSource::label($file) . " imports {$import}");
            }
        }
    }

    #[Test]
    public function there_are_no_static_properties_in_request_scoped_classes(): void
    {
        foreach (PhpSource::files() as $file) {
            $this->assertDoesNotMatchRegularExpression(
                '/\bstatic\s+(?:(?:private|protected|public)\s+)?(?:\?\s*)?[\w\\\\|]*\s*\$\w+/',
                PhpSource::codeOf($file),
                PhpSource::label($file),
            );
        }
    }

    #[Test]
    public function outbound_http_is_only_the_kernels_port_and_no_vendor_sdk_is_imported(): void
    {
        foreach (PhpSource::files() as $file) {
            $code = PhpSource::codeOf($file);

            foreach (['curl_init(', 'curl_exec(', 'GuzzleHttp', 'Kreait', 'Google\\', 'Firebase\\', 'file_get_contents(\'http', 'stream_context_create('] as $needle) {
                $this->assertStringNotContainsString($needle, $code, PhpSource::label($file) . " reaches {$needle}");
            }
        }
    }

    // ──────────────────────────────────────────────────────────────────────
    // THE ERRORS: NO VENDOR EXCEPTION ESCAPES, AND NO BODY ESCAPES
    // ──────────────────────────────────────────────────────────────────────

    #[Test]
    public function no_vendor_exception_escapes_the_repository_layer(): void
    {
        foreach (self::persistence() as $file) {
            $code = PhpSource::codeOf($file);

            if (preg_match('/->(?:query|queryOne|execute|upsert|lastInsertId)\s*\(/', $code) !== 1) {
                continue;
            }

            $this->assertStringContainsString('catch (\\PDOException', $code, PhpSource::label($file) . ' does not translate PDO');
            $this->assertStringContainsString('RepositoryException', $code, PhpSource::label($file));
        }
    }

    #[Test]
    public function the_gateway_translates_every_failure_and_never_copies_a_body(): void
    {
        $code = PhpSource::codeOf(dirname(__DIR__, 2) . '/Infrastructure/Gateways/FirestoreChatGateway.php');

        $this->assertStringContainsString('catch (\\Throwable $e)', $code, 'the gateway catches every vendor failure');
        $this->assertStringContainsString('GatewayException', $code);

        // HttpClientResponse::throw() copies 500 bytes of the body into its context.
        $this->assertStringNotContainsString('->throw(', $code, 'the kernel helper copies the response body');
    }

    #[Test]
    public function a_message_body_never_reaches_a_log_a_context_or_an_exception(): void
    {
        // Every call that writes somewhere a human or a collector reads: a logger, an
        // error_log, a named `context:` argument, an exception constructor, a refusal.
        // Its statement must not carry the text, the body, the PIN or the token.
        $sinks = '/(?:error_log\s*\(|->(?:emergency|alert|critical|error|warning|notice|info|debug|log)\s*\(|\bcontext\s*:|new\s+\\\\?[A-Za-z\\\\]*Exception\s*\(|\bMessagingRefused::\w+\s*\()/';

        $secrets = ['$text', '->text', '$body', '->body', "'body'", "'text'", '$pin', '$token'];

        foreach (self::codes() as $file => $code) {
            preg_match_all($sinks, $code, $matches, PREG_OFFSET_CAPTURE);

            foreach ($matches[0] as [$sink, $offset]) {
                $statement = substr($code, $offset, 400);
                $end = strpos($statement, ';');
                $statement = $end === false ? $statement : substr($statement, 0, $end);

                foreach ($secrets as $secret) {
                    $this->assertStringNotContainsString(
                        $secret,
                        $statement,
                        PhpSource::label($file) . " sends {$secret} to «{$sink}»",
                    );
                }
            }
        }
    }

    #[Test]
    public function every_parameter_that_carries_a_message_or_a_code_is_marked_sensitive(): void
    {
        // Measured on PHP 8.5.12: without the attribute, json_encode($e->getTrace())
        // carries the whole value. The sensitive names are the message text, the PIN
        // and the token. (`$raw` on Body::from is marked by hand; an id is not a secret.)
        $sensitive = ['text', 'body', 'pin', 'token'];

        foreach (self::codes() as $file => $code) {
            preg_match_all('/function\s+\w+\s*\(([^()]*(?:\([^()]*\)[^()]*)*)\)/', $code, $signatures);

            foreach ($signatures[1] as $params) {
                foreach (preg_split('/,(?![^(]*\))/', $params) ?: [] as $param) {
                    if (!preg_match('/\$(' . implode('|', $sensitive) . ')\b/', $param, $name)) {
                        continue;
                    }

                    $this->assertStringContainsString(
                        'SensitiveParameter',
                        $param,
                        PhpSource::label($file) . " parameter \${$name[1]} is not #[\\SensitiveParameter]",
                    );
                }
            }
        }
    }

    #[Test]
    public function the_module_publishes_no_integration_or_domain_event(): void
    {
        foreach (self::codes() as $file => $code) {
            $this->assertDoesNotMatchRegularExpression(
                '/implements[^{]*(?:IntegrationEventContract|DomainEventContract|EventListenerContract)/',
                $code,
                PhpSource::label($file),
            );
        }
    }

    // ──────────────────────────────────────────────────────────────────────
    // THE AUTHOR AND THE MIGRATIONS
    // ──────────────────────────────────────────────────────────────────────

    #[Test]
    public function the_author_is_built_in_exactly_one_place(): void
    {
        // The identity is turned into an Author in the Provider and nowhere else, so
        // there is one rule for what a guest is and one rule for what a role means.
        $builders = [];

        foreach (self::codes() as $file => $code) {
            if (preg_match('/\bAuthor::of\s*\(/', $code)) {
                $builders[] = PhpSource::label($file);
            }
        }

        $this->assertSame(['Provider.php'], $builders);
    }

    /**
     * The literals that interpolate: double-quoted strings and heredocs that contain a
     * variable. Single-quoted strings are skipped, because they provably cannot.
     *
     * @return list<string>
     */
    private static function interpolatedStrings(string $file): array
    {
        $out = [];
        $tokens = token_get_all((string) file_get_contents($file));
        $count = count($tokens);

        for ($i = 0; $i < $count; $i++) {
            $token = $tokens[$i];

            if ($token === '"' || (is_array($token) && $token[0] === T_START_HEREDOC)) {
                $closing = $token === '"' ? '"' : T_END_HEREDOC;
                $literal = '';
                $variable = false;

                for ($j = $i + 1; $j < $count; $j++) {
                    $inner = $tokens[$j];

                    if ($inner === $closing || (is_array($inner) && $closing === T_END_HEREDOC && $inner[0] === T_END_HEREDOC)) {
                        break;
                    }

                    if (is_array($inner) && $inner[0] === T_VARIABLE) {
                        $variable = true;
                    }

                    $literal .= is_array($inner) ? $inner[1] : $inner;
                }

                if ($variable) {
                    $out[] = $literal;
                }

                $i = $j;
            }
        }

        return $out;
    }
}
