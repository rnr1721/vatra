<?php

declare(strict_types=1);

namespace App\Infrastructure\Cli;

use App\Application\Access\Authenticate;
use App\Application\Task\Attachments;
use App\Application\Workspace\Invitations;
use App\Domain\Actor\Actor;
use App\Domain\Shared\DomainError;
use App\Infrastructure\Http\View;
use App\Infrastructure\Mcp\ApiRequest;
use App\Infrastructure\Mcp\Toolbox;
use App\Infrastructure\Mcp\ToolCaller;
use Doctrine\ORM\EntityManagerInterface;
use App\Domain\Shared\Uuid;
use App\Infrastructure\Http\ApiResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Response;

/**
 * Vatra for someone who sits at the same machine: the tools of MCP as commands, without a server.
 * It is one more door to the same API, so permissions, rules and the journal are the same. People start it as ./vatra.
 */
#[AsCommand('app:use', 'Work in Vatra from the command line, see ./vatra help')]
final class UseCommand extends Command
{
    private const int NOT_YET = 3;
    private const int NOBODY = 4;
    private const array METHODS = ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'];

    public function __construct(
        private readonly Toolbox $toolbox,
        private readonly ToolCaller $caller,
        private readonly Authenticate $authenticate,
        private readonly Invitations $invitations,
        private readonly Attachments $attachments,
        private readonly EntityManagerInterface $em,
        #[Autowire('%env(default:cli_home:VATRA_HOME)%')] private readonly string $home,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('words', InputArgument::IS_ARRAY, 'A command and its arguments as name=value');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        /** @var list<string> $words */
        $words = $input->getArgument('words');
        $command = array_shift($words) ?? 'help';
        try {
            return match (true) {
                'help' === $command => $this->help($words[0] ?? null, $output),
                'login' === $command => $this->login($words[0] ?? '', $output),
                'join' === $command => $this->join($words, $output),
                'attach' === $command => $this->attach($words, $output),
                'wait' === $command => $this->wait($words[0] ?? '600', $output),
                \in_array($command, self::METHODS, true) => $this->show($this->answer(ApiRequest::NAME, $this->api($command, $words)), $output),
                default => $this->show($this->answer(self::name($command), $this->arguments(self::name($command), $words)), $output),
            };
        } catch (DomainError $error) {
            $output->writeln(ToolCaller::refusal($error), OutputInterface::OUTPUT_RAW);

            return Command::FAILURE;
        }
    }

    /** @param array<string, mixed> $arguments */
    private function answer(string $name, array $arguments): Response
    {
        $me = $this->me();
        for ($try = 0; ; ++$try) {
            $response = $this->caller->request($me, $name, $arguments) ?? throw self::unknown($name);
            // Someone else is writing. Nothing has been changed, so it is safe to repeat.
            if (503 !== $response->getStatusCode() || $try >= 10) {
                return $response;
            }
            usleep(200000);
        }
    }

    private function show(Response $response, OutputInterface $output): int
    {
        if ($response instanceof StreamedResponse) {
            $response->sendContent(); // A file, as it is: ./vatra GET /attachments/<id>/content > plan.png

            return Command::SUCCESS;
        }
        $body = (string) $response->getContent();
        $data = json_decode($body);
        if ('' !== $body) {
            $pretty = $output->isDecorated() ? \JSON_PRETTY_PRINT : 0;
            $output->writeln(json_encode($data, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES | \JSON_PRESERVE_ZERO_FRACTION | $pretty), OutputInterface::OUTPUT_RAW);
        }
        if (202 === $response->getStatusCode()) {
            fwrite(\STDERR, "NOT DONE YET: a rule of the project asks for approval. The task has not changed.\n");

            return self::NOT_YET;
        }

        return $response->getStatusCode() < 400 ? Command::SUCCESS : Command::FAILURE;
    }

    /**
     * Returns as soon as something concerns me: at once if there is something already.
     * Nobody may ever come, and whoever waits forever hangs. So without a number it is ten minutes, and forever has to be asked for.
     */
    private function wait(string $seconds, OutputInterface $output): int
    {
        if (1 !== preg_match('/^(\d{1,8}|forever)$/D', $seconds)) {
            throw new DomainError('invalid_argument', 'Usage: ./vatra wait [seconds], or ./vatra wait forever.');
        }
        $until = 'forever' === $seconds ? \PHP_INT_MAX : time() + (int) $seconds;
        while (true) {
            $response = $this->answer('check_inbox', []);
            if ($response->getStatusCode() >= 400 || [] !== json_decode((string) $response->getContent(), true)['items']) {
                return $this->show($response, $output);
            }
            $left = $until - time();
            if ($left <= 0) {
                $this->show($response, $output);
                fwrite(\STDERR, "Nobody has come. Go on with your own: ./vatra list_tasks assignee=me\n");

                return self::NOBODY;
            }
            $this->em->clear(); // Others write to the same database, so nothing may be remembered.
            sleep(min(2, $left));
        }
    }

    /** @param list<string> $words */
    private function attach(array $words, OutputInterface $output): int
    {
        $given = array_column(array_map(self::pair(...), $words), 1, 0);
        $path = $given['file'] ?? null;
        if (!isset($given['task_id'], $path)) {
            throw new DomainError('field_required', 'Usage: ./vatra attach task_id=WEB-12 file=plan.png [name="Another name.png"]');
        }
        $path = str_starts_with($path, '/') ? $path : (getenv('VATRA_FROM') ?: '.').'/'.$path;
        $file = is_file($path) ? @fopen($path, 'r') : false;
        if (false === $file) {
            throw new DomainError('file_not_found', \sprintf('There is no file %s here, or it cannot be read.', $path));
        }
        $task = $this->answer('get_task', ['task_id' => $given['task_id']]);
        if ($task->getStatusCode() >= 400) {
            return $this->show($task, $output);
        }
        $me = $this->me();
        $id = json_decode((string) $task->getContent(), true)['task']['id'];
        $added = $this->attachments->add($me->id(), Uuid::fromString($id), $given['name'] ?? basename($path), null, $file);

        return $this->show(new ApiResponse(View::attachment($added, $me), 201), $output);
    }

    private function me(): Actor
    {
        $token = getenv('VATRA_TOKEN') ?: trim((string) @file_get_contents($this->home.'/token'));
        if ('' === $token) {
            throw new DomainError('no_token', 'I do not know who you are. Run ./vatra login <token>, or ./vatra join <invitation code> name="Your name". Whoever has lost a token: php backend/bin/console app:actors, then app:token <actor id>.');
        }

        return ($this->authenticate)($token) ?? throw new DomainError('unauthorized', 'This token does not work here. Run ./vatra login <token> with another one.');
    }

    private function login(#[\SensitiveParameter] string $token, OutputInterface $output): int
    {
        $actor = ($this->authenticate)($token) ?? throw new DomainError('unauthorized', 'This token does not work here.');
        $this->remember($token);
        $output->writeln(Json::line(['id' => $actor->id()->value, 'name' => $actor->name()]), OutputInterface::OUTPUT_RAW);

        return Command::SUCCESS;
    }

    /** @param list<string> $words */
    private function join(array $words, OutputInterface $output): int
    {
        $code = array_shift($words) ?? throw new DomainError('field_required', 'Usage: ./vatra join <invitation code> name="Your name"');
        $given = [];
        foreach ($words as $word) {
            [$name, $value] = self::pair($word);
            $given[$name] = $value;
        }
        // With a name someone new comes in. Without one I join as myself.
        $joined = isset($given['name'])
            ? $this->invitations->accept($code, null, $given['name'], $given['label'] ?? null)
            : $this->invitations->accept($code, $this->me(), null, null);
        if (null !== $joined->token) {
            $this->remember($joined->token->plain);
        }
        $output->writeln(Json::line([
            'id' => $joined->actor->id()->value,
            'name' => $joined->actor->name(),
            'workspace' => $joined->workspace->name(),
            'project' => $joined->project?->key(),
        ]), OutputInterface::OUTPUT_RAW);

        return Command::SUCCESS;
    }

    private function remember(#[\SensitiveParameter] string $token): void
    {
        @mkdir($this->home, 0700, true);
        $new = $this->home.'/token.new';
        file_put_contents($new, '');
        chmod($new, 0600);
        file_put_contents($new, $token."\n");
        rename($new, $this->home.'/token');
    }

    private function help(?string $about, OutputInterface $output): int
    {
        $lines = [];
        foreach ($this->toolbox->definitions() as $tool) {
            if (null === $about) {
                $lines[] = \sprintf('  %-22s %s', $tool['name'], explode('. ', $tool['description'])[0]);
            } elseif (self::name($about) === $tool['name']) {
                $lines[] = $tool['name'].': '.$tool['description'];
                foreach ((array) $tool['inputSchema']['properties'] as $name => $schema) {
                    $lines[] = \sprintf('  %-20s %s%s%s', $name, \in_array($name, $tool['inputSchema']['required'], true) ? '(required) ' : '', $schema['description'] ?? '', isset($schema['enum']) ? ' One of: '.implode(', ', $schema['enum']).'.' : '');
                }
            }
        }
        if ([] === $lines) {
            throw self::unknown(self::name((string) $about));
        }
        if (null === $about) {
            array_unshift($lines, 'Vatra without a server. The answer is JSON, errors too.', '',
                '  ./vatra <command> name=value …', '',
                '  ./vatra create_task project_id=WEB title="Write the docs" fields.priority=High',
                '  ./vatra update_task task_id=WEB-12 version=3 status_id=… note="Checked by hand"',
                '  ./vatra add_comment task_id=WEB-12 body=-        "-" reads the value from the input',
                '  ./vatra GET /projects                            any other request to the API', '');
            array_push($lines, '',
                '  attach task_id= file=  Attach a file. To get one: GET /attachments/<id>/content > plan.png',
                '  wait [seconds]         Wait until something concerns you, then show the inbox. 600 if not said, or "forever"',
                '  login <token>          Remember who you are. VATRA_TOKEN in the environment is stronger',
                '  join <code> name=…     Come in by an invitation as someone new, without name= as yourself',
                '  help <command>         All its arguments', '',
                'Exit codes: 0 done, 1 refused, 3 not done yet because a rule asks for approval, 4 waited and nobody came.');
        }
        $output->writeln($lines, OutputInterface::OUTPUT_RAW);

        return Command::SUCCESS;
    }

    /**
     * @param list<string> $words
     *
     * @return array<string, mixed>
     */
    private function arguments(string $tool, array $words): array
    {
        $schemas = null;
        foreach ($this->toolbox->definitions() as $definition) {
            if ($definition['name'] === $tool) {
                $schemas = (array) $definition['inputSchema']['properties'];
            }
        }
        $schemas ?? throw self::unknown($tool);

        $arguments = [];
        foreach ($words as $word) {
            [$name, $value] = self::pair($word);
            [$name, $part] = explode('.', $name, 2) + [1 => null];
            if (null !== $part) {
                $arguments[$name][$part] = self::guess($value); // fields.priority=High
                continue;
            }
            $types = (array) ($schemas[$name]['type'] ?? 'string');
            $arguments[$name] = match (true) {
                'null' === $value && \in_array('null', $types, true) => null,
                \in_array('string', $types, true) => $value,
                \in_array('array', $types, true) && !str_starts_with($value, '[') => explode(',', $value),
                default => self::guess($value),
            };
        }

        return $arguments;
    }

    /**
     * @param list<string> $words
     *
     * @return array<string, mixed>
     */
    private function api(string $method, array $words): array
    {
        $path = array_shift($words) ?? '/';
        $body = [];
        foreach ($words as $word) {
            [$name, $value] = self::pair($word);
            $body[$name] = self::guess($value);
        }

        return ['method' => $method, 'path' => str_starts_with($path, View::API) ? $path : rtrim(View::API.$path, '/')] + ([] === $body ? [] : ['body' => $body]);
    }

    /** @return array{string, string} */
    private static function pair(string $word): array
    {
        $parts = explode('=', $word, 2);
        if (!isset($parts[1])) {
            throw new DomainError('invalid_argument', \sprintf('Arguments look like name=value, and "%s" does not.', $word));
        }

        return [$parts[0], '-' === $parts[1] ? rtrim((string) stream_get_contents(\STDIN), "\n") : $parts[1]];
    }

    /** 3 is a number, null is nothing, [1] is a list, and everything that is not JSON is a text. */
    private static function guess(string $value): mixed
    {
        $data = json_decode($value, true);

        return null === $data && 'null' !== $value ? $value : $data;
    }

    private static function name(string $command): string
    {
        return str_replace('-', '_', $command);
    }

    private static function unknown(string $name): DomainError
    {
        return new DomainError('unknown_command', \sprintf('There is no command "%s". See ./vatra help.', $name));
    }
}
