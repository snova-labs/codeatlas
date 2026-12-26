<?php

declare(strict_types=1);

namespace CodeAtlas\Analyzers\Events;

use CodeAtlas\Analyzers\Events\DTOs\DispatchSite;
use CodeAtlas\Analyzers\Events\DTOs\EventData;
use CodeAtlas\Analyzers\Events\DTOs\ListenerData;
use CodeAtlas\Analyzers\Events\Enums\ListenerSource;
use CodeAtlas\Analyzers\Events\Extraction\DispatchExtractor;
use CodeAtlas\Analyzers\Events\Extraction\EventExtractor;
use CodeAtlas\Analyzers\Events\Extraction\ListenerExtractor;
use CodeAtlas\Analyzers\Events\Extraction\ModelDispatchExtractor;
use CodeAtlas\Analyzers\Events\Extraction\RegistrationExtractor;
use CodeAtlas\Contracts\AnalyzerInterface;
use CodeAtlas\Contracts\Enums\EdgeType;
use CodeAtlas\Contracts\Enums\FileType;
use CodeAtlas\Contracts\Enums\NodeType;
use CodeAtlas\Contracts\Enums\Severity;
use CodeAtlas\Contracts\Exceptions\ParserException;
use CodeAtlas\Contracts\Graph\Edge;
use CodeAtlas\Contracts\Graph\Node;
use CodeAtlas\Contracts\ParserInterface;
use CodeAtlas\Contracts\ValueObjects\AnalysisError;
use CodeAtlas\Contracts\ValueObjects\AnalysisResult;
use CodeAtlas\Contracts\ValueObjects\FileReference;
use CodeAtlas\Contracts\ValueObjects\ProjectContext;
use CodeAtlas\Core\Parser\ParsedFile;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * Extracts Laravel's event system: event classes, the listeners wired to
 * them, and the places each event is dispatched from.
 *
 * This closes the last synthesized endpoint in the graph. Since v0.2.0 the
 * UI has drawn `event::` nodes from edges alone, because models and
 * services dispatch events that no analyzer produced; they now carry a
 * payload, their listeners, and where they fire.
 *
 * The wiring is the interesting part, and it is not one thing. Laravel
 * pairs a listener to an event through an EventServiceProvider's `$listen`
 * array, through auto-discovery of the `handle()` type-hint, or through an
 * `Event::listen()` call — and those are not equally certain. The
 * distinction is kept rather than flattened; see ListenerSource.
 *
 * Output:
 *   - one event node per class (ID: event::{fqcn} — exactly what the model
 *     and service analyzers already target)
 *   - one listener node per class (ID: listener::{fqcn})
 *   - ListensTo edges listener → event, the direction JSON_SCHEMA.md fixes
 *   - Dispatches edges dispatcher → event, one per dispatching class
 */
final class EventAnalyzer implements AnalyzerInterface
{
    /**
     * Where a dispatching class sits in the graph, by namespace, so a
     * Dispatches edge starts from the node another analyzer already
     * emitted rather than from an invented one.
     *
     * Deliberately the same table the controller, service and repository
     * analyzers use: the node ID convention is the contract between
     * analyzers.
     */
    private const DISPATCHER_TYPES = [
        'App\\Http\\Controllers\\' => NodeType::Controller,
        'App\\Services\\' => NodeType::Service,
        'App\\Repositories\\' => NodeType::Repository,
        'App\\Models\\' => NodeType::Model,
        'App\\Jobs\\' => NodeType::Job,
        'App\\Listeners\\' => NodeType::Listener,
        'App\\Console\\Commands\\' => NodeType::Command,
    ];

    /**
     * File types searched for dispatch sites. An event fires from wherever
     * the work happens, so this is deliberately wide — but it is a fixed
     * list rather than "every file", because parsing Blade views and
     * migrations to find an `event()` call costs more than it returns.
     */
    private const DISPATCH_SOURCES = [
        FileType::Controller,
        FileType::Service,
        FileType::Repository,
        FileType::Model,
        FileType::Job,
        FileType::Listener,
        FileType::Command,
        FileType::Event,
    ];

    /**
     * Files already parsed this run, by absolute path. Null marks one
     * that would not parse, so a broken file is reported once rather
     * than on every pass that reaches it.
     *
     * @var array<string, ParsedFile|null>
     */
    private array $parsed = [];

    /**
     * Where each event and listener class was found, so a node can carry
     * its file. Keyed by FQCN, and absent for a class named only by a
     * registration or a dispatch site — which is what marks it
     * referenced-only.
     *
     * @var array<string, FileReference>
     */
    private array $files = [];

    public function __construct(
        private readonly ParserInterface $parser,
        private readonly LoggerInterface $logger = new NullLogger(),
    ) {}

    public function name(): string
    {
        return 'events';
    }

    public function supportedNodeTypes(): array
    {
        return [NodeType::Event, NodeType::Listener];
    }

    public function analyze(ProjectContext $context): AnalysisResult
    {
        $errors = [];

        [$events, $eventErrors] = $this->events($context);
        [$listeners, $listenerErrors] = $this->listeners($context);
        [$registrations, $registrationErrors] = $this->registrations($context);
        [$dispatches, $dispatchErrors] = $this->dispatches($context);

        $errors = [...$errors, ...$eventErrors, ...$listenerErrors, ...$registrationErrors, ...$dispatchErrors];

        $listeners = $this->applyRegistrations($listeners, $registrations);
        $wired = $this->wire($events, $listeners, $dispatches);

        return new AnalysisResult(
            analyzer: $this->name(),
            nodes: $this->nodes($wired, $listeners),
            edges: $this->edges($wired, $listeners),
            metadata: [
                'events' => count($wired),
                'listeners' => count($listeners),
                'dispatch_sites' => array_sum(array_map(count(...), $dispatches)),
                'events_dispatched' => count(array_filter($wired, static fn(EventData $e): bool => $e->dispatched())),
                'events_without_listeners' => count(
                    array_filter($wired, static fn(EventData $e): bool => $e->listeners === []),
                ),
                'listeners_unwired' => count(
                    array_filter($listeners, static fn(ListenerData $l): bool => $l->handles === null),
                ),
                'broadcast_events' => count(array_filter($wired, static fn(EventData $e): bool => $e->broadcast)),
                'files_analyzed' => count(array_filter($this->parsed, static fn(?ParsedFile $p): bool => $p !== null)),
                'files_skipped' => count(array_filter($this->parsed, static fn(?ParsedFile $p): bool => $p === null)),
            ],
            errors: $errors,
        );
    }

    /**
     * @return array{0: array<string, EventData>, 1: list<AnalysisError>}
     */
    private function events(ProjectContext $context): array
    {
        $events = [];
        $errors = [];
        $skipped = 0;

        foreach ($context->filesOfType(FileType::Event) as $file) {
            $parsed = $this->parse($file, $errors, $skipped);

            if ($parsed === null) {
                continue;
            }


            foreach ((new EventExtractor($parsed))->extractAll() as $event) {
                $events[$event->fqcn] = $event;
                $this->files[$event->fqcn] = $file;
            }
        }

        return [$events, $errors];
    }

    /**
     * @return array{0: array<string, ListenerData>, 1: list<AnalysisError>}
     */
    private function listeners(ProjectContext $context): array
    {
        $listeners = [];
        $errors = [];
        $skipped = 0;

        foreach ($context->filesOfType(FileType::Listener) as $file) {
            $parsed = $this->parse($file, $errors, $skipped);

            if ($parsed === null) {
                continue;
            }


            foreach ((new ListenerExtractor($parsed))->extractAll() as $listener) {
                $listeners[$listener->fqcn] = $listener;
                $this->files[$listener->fqcn] = $file;
            }
        }

        return [$listeners, $errors];
    }

    /**
     * @return array{0: array<string, list<array{listener: string, source: ListenerSource}>>, 1: list<AnalysisError>}
     */
    private function registrations(ProjectContext $context): array
    {
        $registrations = [];
        $errors = [];
        $skipped = 0;

        foreach ($context->filesOfType(FileType::Provider) as $file) {
            $parsed = $this->parse($file, $errors, $skipped);

            if ($parsed === null) {
                continue;
            }


            foreach ((new RegistrationExtractor($parsed))->extract() as $event => $listeners) {
                $registrations[$event] = [...($registrations[$event] ?? []), ...$listeners];
            }
        }

        return [$registrations, $errors];
    }

    /**
     * Event FQCN => the sites that dispatch it.
     *
     * @return array{0: array<string, list<DispatchSite>>, 1: list<AnalysisError>}
     */
    private function dispatches(ProjectContext $context): array
    {
        $byEvent = [];
        $errors = [];
        $skipped = 0;

        foreach (self::DISPATCH_SOURCES as $type) {
            foreach ($context->filesOfType($type) as $file) {
                $parsed = $this->parse($file, $errors, $skipped);

                if ($parsed === null) {
                    continue;
                }


                $sites = (new DispatchExtractor($parsed))->extract();

                if ($type === FileType::Model) {
                    $sites = [...$sites, ...(new ModelDispatchExtractor($parsed))->extract()];
                }

                foreach ($sites as $site) {
                    $byEvent[$site->event] ??= [];
                    $byEvent[$site->event][] = $site;
                }
            }
        }

        return [$byEvent, $errors];
    }

    /**
     * Overlay what the providers declared onto what the listener classes
     * said about themselves.
     *
     * @param array<string, ListenerData> $listeners
     * @param array<string, list<array{listener: string, source: ListenerSource}>> $registrations
     *
     * @return array<string, ListenerData>
     */
    private function applyRegistrations(array $listeners, array $registrations): array
    {
        foreach ($registrations as $event => $registered) {
            foreach ($registered as $entry) {
                $fqcn = $entry['listener'];

                if (!isset($listeners[$fqcn])) {
                    // Registered but with no class of its own in the
                    // project — a framework listener, or one outside the
                    // scanned paths. It is still a real wiring, so it gets
                    // a node from what the registration says.
                    $listeners[$fqcn] = $this->registeredOnly($fqcn, $event, $entry['source']);

                    continue;
                }

                $listeners[$fqcn] = $listeners[$fqcn]->withEvent($event, $entry['source']);
            }
        }

        return $listeners;
    }

    private function registeredOnly(string $fqcn, string $event, ListenerSource $source): ListenerData
    {
        $position = strrpos($fqcn, '\\');

        return new ListenerData(
            fqcn: $fqcn,
            name: $position === false ? $fqcn : substr($fqcn, $position + 1),
            namespace: $position === false ? null : substr($fqcn, 0, $position),
            handles: $event,
            source: $source,
            queued: false,
            queue: null,
            connection: null,
            abstract: false,
        );
    }

    /**
     * Attach each event's listeners and dispatch sites.
     *
     * An event named only by a listener or a dispatch site — one declared
     * outside the scanned paths, or in a package — gets an entry too, so
     * the wiring is still visible.
     *
     * @param array<string, EventData> $events
     * @param array<string, ListenerData> $listeners
     * @param array<string, list<DispatchSite>> $dispatches
     *
     * @return array<string, EventData>
     */
    private function wire(array $events, array $listeners, array $dispatches): array
    {
        foreach ($listeners as $listener) {
            if ($listener->handles !== null && !isset($events[$listener->handles])) {
                $events[$listener->handles] = $this->referencedEvent($listener->handles);
            }
        }

        foreach (array_keys($dispatches) as $fqcn) {
            if (!isset($events[$fqcn])) {
                $events[$fqcn] = $this->referencedEvent($fqcn);
            }
        }

        $wired = [];

        foreach ($events as $fqcn => $event) {
            $attached = [];

            foreach ($listeners as $listener) {
                if ($listener->handles === $fqcn) {
                    $attached[] = $listener;
                }
            }

            $wired[$fqcn] = $event->with($attached, $dispatches[$fqcn] ?? []);
        }

        return $wired;
    }

    private function referencedEvent(string $fqcn): EventData
    {
        $position = strrpos($fqcn, '\\');

        return new EventData(
            fqcn: $fqcn,
            name: $position === false ? $fqcn : substr($fqcn, $position + 1),
            namespace: $position === false ? null : substr($fqcn, 0, $position),
            properties: [],
            interfaces: [],
            traits: [],
            broadcast: false,
            abstract: false,
        );
    }

    /**
     * @param array<string, EventData> $events
     * @param array<string, ListenerData> $listeners
     *
     * @return list<Node>
     */
    private function nodes(array $events, array $listeners): array
    {
        $nodes = [];
        $emitted = [];

        foreach ($events as $event) {
            $node = $this->eventNode($event);

            if (!isset($emitted[$node->id()])) {
                $emitted[$node->id()] = true;
                $nodes[] = $node;
            }
        }

        foreach ($listeners as $listener) {
            $node = $this->listenerNode($listener);

            if (!isset($emitted[$node->id()])) {
                $emitted[$node->id()] = true;
                $nodes[] = $node;
            }
        }

        return $nodes;
    }

    private function eventNode(EventData $event): Node
    {
        $tags = [];
        $file = $this->files[$event->fqcn] ?? null;

        if ($event->broadcast) {
            $tags[] = 'broadcast';
        }

        if ($event->abstract) {
            $tags[] = 'abstract';
        }

        if ($event->listeners === []) {
            $tags[] = 'no-listeners';
        }

        if (!$event->dispatched()) {
            $tags[] = 'never-dispatched';
        }

        if ($file === null) {
            $tags[] = 'referenced';
        }

        return Node::make(
            type: NodeType::Event,
            qualifier: $event->fqcn,
            label: $event->name,
            group: $event->namespace,
            file: $this->located($file, $event->line),
            metadata: [...$event->toArray(), 'referenced_only' => $file === null],
            tags: $tags,
        );
    }

    private function listenerNode(ListenerData $listener): Node
    {
        $tags = [];
        $file = $this->files[$listener->fqcn] ?? null;

        if ($listener->queued) {
            $tags[] = 'queued';
        }

        if ($listener->abstract) {
            $tags[] = 'abstract';
        }

        if ($listener->handles === null) {
            $tags[] = 'unwired';
        }

        if ($listener->source !== null && !$listener->source->isDeclared()) {
            $tags[] = 'listener-inferred';
        }

        if ($file === null) {
            $tags[] = 'referenced';
        }

        return Node::make(
            type: NodeType::Listener,
            qualifier: $listener->fqcn,
            label: $listener->name,
            group: $listener->namespace,
            file: $this->located($file, $listener->line),
            metadata: [...$listener->toNodeArray(), 'referenced_only' => $file === null],
            tags: $tags,
        );
    }

    /**
     * @param array<string, EventData> $events
     * @param array<string, ListenerData> $listeners
     *
     * @return list<Edge>
     */
    private function edges(array $events, array $listeners): array
    {
        $edges = [];

        foreach ($listeners as $listener) {
            if ($listener->handles === null) {
                continue;
            }

            $edges[] = Edge::make(
                source: NodeType::Listener->id($listener->fqcn),
                target: NodeType::Event->id($listener->handles),
                type: EdgeType::ListensTo,
                label: $listener->queued ? 'handles (queued)' : 'handles',
                metadata: [
                    'source' => $listener->source?->value,
                    'queued' => $listener->queued,
                    'queue' => $listener->queue,
                ],
            );
        }

        foreach ($events as $event) {
            foreach ($this->dispatchEdges($event) as $edge) {
                $edges[] = $edge;
            }
        }

        return $edges;
    }

    /**
     * One Dispatches edge per dispatching class, not per call site.
     *
     * Edge IDs derive from source, target and type (Edge::make), so a
     * service dispatching the same event from two methods would otherwise
     * produce two edges that collapse into one, silently losing a label.
     * Each dispatcher gets a single edge whose metadata lists every site.
     *
     * @return list<Edge>
     */
    private function dispatchEdges(EventData $event): array
    {
        $byClass = [];

        foreach ($event->dispatchSites as $site) {
            // A model's $dispatchesEvents is read for dispatched_by, but
            // the edge for it belongs to the model analyzer, which emits
            // it already. Emitting it here too would mean two analyzers
            // writing the same source→target→type, and Edge::make builds
            // its ID from exactly those three.
            if (!$site->style->isCallSite()) {
                continue;
            }

            $byClass[$site->class] ??= [];
            $byClass[$site->class][] = $site;
        }

        $edges = [];

        foreach ($byClass as $class => $sites) {
            $source = $this->dispatcherNodeId($class);

            if ($source === null) {
                continue;
            }

            $methods = [];

            foreach ($sites as $site) {
                if ($site->method !== null && !in_array($site->method, $methods, true)) {
                    $methods[] = $site->method;
                }
            }

            $edges[] = Edge::make(
                source: $source,
                target: NodeType::Event->id($event->fqcn),
                type: EdgeType::Dispatches,
                label: count($methods) === 1 ? $methods[0] . '()' : 'dispatches',
                metadata: [
                    'methods' => $methods,
                    'sites' => array_map(static fn(DispatchSite $s): array => $s->toArray(), $sites),
                ],
            );
        }

        return $edges;
    }

    /**
     * The node ID a dispatching class already has, by namespace
     * convention. Null when the class is not one of the kinds another
     * analyzer emits, rather than inventing a node for it.
     */
    private function dispatcherNodeId(string $fqcn): ?string
    {
        foreach (self::DISPATCHER_TYPES as $prefix => $type) {
            if (str_starts_with($fqcn, $prefix)) {
                return $type->id($fqcn);
            }
        }

        return null;
    }

    /**
     * A file reference carrying the line the class was declared on, where
     * both are known.
     *
     * A class named only by a registration or a dispatch has no file and
     * no line — the two are null together — so neither is invented here.
     */
    private function located(?FileReference $file, ?int $line): ?FileReference
    {
        if ($file === null) {
            return null;
        }

        return $line === null ? $file : $file->withLineRange($line);
    }

    /**
     * Parse a file once, however many passes ask for it.
     *
     * Events and listeners are read for their own shape and again for the
     * dispatch sites inside them, so without this the parser runs twice
     * over the same file and `files_analyzed` reports more files than the
     * project has. The cache also records which paths were read, so that
     * count is distinct files rather than a sum of passes.
     *
     * @param list<AnalysisError> $errors
     */
    private function parse(FileReference $file, array &$errors, int &$skipped): ?ParsedFile
    {
        if (array_key_exists($file->absolutePath, $this->parsed)) {
            return $this->parsed[$file->absolutePath];
        }

        try {
            $parsed = $this->parser->parse($file->absolutePath);
            assert($parsed instanceof ParsedFile);
            $this->parsed[$file->absolutePath] = $parsed;

            return $parsed;
        } catch (ParserException $e) {
            $this->parsed[$file->absolutePath] = null;
            $skipped++;
            $this->logger->warning('Skipping unparseable file {path}: {message}', [
                'path' => $file->path,
                'message' => $e->getMessage(),
            ]);
            $errors[] = new AnalysisError(
                analyzer: $this->name(),
                severity: Severity::Warning,
                message: "Could not parse {$file->path}: {$e->getMessage()}",
                file: $file->path,
                exception: $e::class,
            );

            return null;
        }
    }
}
