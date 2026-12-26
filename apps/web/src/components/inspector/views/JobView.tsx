import { Group, Row } from '../primitives';
import { shortType } from '../../../lib/php-types';
import { isQueueingStyle } from '../../../types/analysis';
import type { JobDispatchSite, JobMetadata } from '../../../types/analysis';

/**
 * Typed detail view for a job node.
 *
 * Three things here are worth more than the raw fields.
 *
 * A job can implement ShouldQueue and still never reach a queue, if every
 * dispatch of it is `dispatchSync` or `dispatchAfterResponse`. That is
 * invisible from the class, so it is called out rather than left to be
 * inferred from a list of styles.
 *
 * Undeclared configuration is shown as Laravel's default being used, not
 * as a value. The default lives in config, which static analysis of the
 * class cannot see; printing `tries: 3` here would be a guess.
 *
 * The two uniqueness contracts are kept apart. ShouldBeUnique holds its
 * lock until the job finishes; ShouldBeUniqueUntilProcessing releases it
 * when the job starts — the difference between a crashed worker blocking
 * the job forever and not.
 */
export function JobView({ meta }: { meta: JobMetadata }): React.JSX.Element {
  const queuedInNameOnly =
    meta.queued &&
    meta.dispatch_sites.length > 0 &&
    meta.chains.length === 0 &&
    !meta.dispatch_sites.some((site) => isQueueingStyle(site.style));

  return (
    <>
      <Row label="FQCN" value={meta.fqcn} />

      {meta.referenced_only ? (
        <div className="flex justify-between gap-3 py-1 text-sm">
          <span className="shrink-0 text-atlas-text-muted">Source</span>
          <span
            className="truncate text-right font-mono text-atlas-warning"
            title="Named by a dispatch or a chain, but its class is not in the scanned source — a package's job, or one outside app/Jobs."
          >
            not in this codebase
          </span>
        </div>
      ) : (
        <Row label="Queued" value={meta.queued ? 'ShouldQueue' : 'runs inline'} />
      )}

      {queuedInNameOnly && (
        <div className="flex justify-between gap-3 py-1 text-sm">
          <span className="shrink-0 text-atlas-text-muted">Warning</span>
          <span
            className="truncate text-right font-mono text-atlas-warning"
            title="Implements ShouldQueue, but every dispatch of it runs the job in the same process. It never reaches a queue."
          >
            never actually queued
          </span>
        </div>
      )}

      {meta.abstract && <Row label="Kind" value="Abstract" />}

      <Group title="Queue configuration">
        <Row label="Queue" value={meta.queue ?? 'default (from config)'} />
        <Row label="Connection" value={meta.connection ?? 'default (from config)'} />
        <Row label="Tries" value={meta.tries === null ? 'default' : String(meta.tries)} />
        <Row
          label="Timeout"
          value={meta.timeout === null ? 'default' : `${String(meta.timeout)}s`}
        />
        <Row
          label="Backoff"
          value={
            meta.backoff.length === 0
              ? 'default'
              : meta.backoff.map((seconds) => `${String(seconds)}s`).join(' → ')
          }
        />
      </Group>

      {(meta.unique || meta.batch) && (
        <Group title="Contracts">
          {meta.uniqueness !== null && (
            <div className="flex justify-between gap-3 py-1 text-sm">
              <span className="shrink-0 text-atlas-text-muted">Unique</span>
              <span
                className="truncate text-right font-mono text-atlas-text-primary"
                title={
                  meta.uniqueness === 'until_processing'
                    ? 'ShouldBeUniqueUntilProcessing — the lock is released when the job starts, so a crashed worker does not block it.'
                    : 'ShouldBeUnique — the lock is held until the job finishes.'
                }
              >
                {meta.uniqueness === 'until_processing' ? 'until processing' : 'until finished'}
              </span>
            </div>
          )}
          {meta.batch && <Row label="Batchable" value="yes" />}
        </Group>
      )}

      {meta.middleware.length > 0 && (
        <Group title={`Middleware (${String(meta.middleware.length)})`}>
          {meta.middleware.map((fqcn) => (
            <div key={fqcn} className="truncate py-0.5 font-mono text-sm text-atlas-text-primary">
              {shortType(fqcn)}
            </div>
          ))}
        </Group>
      )}

      {meta.chains.length > 0 && (
        <Group title={`Chains (${String(meta.chains.length)})`}>
          {meta.chains.map((chain) => (
            <div key={`${chain.origin}:${String(chain.line)}`} className="py-1">
              <div
                className="truncate font-mono text-sm text-atlas-text-primary"
                title={chain.jobs.join(' → ')}
              >
                {chain.jobs.map(shortType).join(' → ')}
              </div>
              <div className="truncate text-xs text-atlas-text-muted">{chain.origin}</div>
            </div>
          ))}
        </Group>
      )}

      {meta.methods.length > 0 && (
        <Group title="Methods">
          <Row label="Declares" value={meta.methods.map((name) => `${name}()`).join(', ')} />
        </Group>
      )}

      <Group title="Dispatched by">
        {meta.dispatched_by.length === 0 ? (
          <span
            className="text-sm text-atlas-warning"
            title="No dispatch CodeAtlas can see. A job dispatched through a variable, or from a package, leaves no trace static analysis can follow."
          >
            No dispatch found in this codebase.
          </span>
        ) : (
          <>
            {meta.dispatch_sites.map((site) => (
              <DispatchRow key={`${site.origin}:${String(site.line)}`} site={site} />
            ))}
            {meta.dispatch_sites.length === 0 &&
              meta.dispatched_by.map((origin) => (
                <Row key={origin} label={shortType(origin)} value="chain" />
              ))}
          </>
        )}
      </Group>
    </>
  );
}

function DispatchRow({ site }: { site: JobDispatchSite }): React.JSX.Element {
  const queues = isQueueingStyle(site.style);

  return (
    <div className="flex justify-between gap-3 py-1 text-sm">
      <span
        className="truncate font-mono text-atlas-text-primary"
        title={`${site.origin} (line ${String(site.line)})`}
      >
        {shortType(site.class)}
        {site.method === null ? '' : `::${site.method}`}
      </span>
      <span
        className={`shrink-0 text-right text-xs ${queues ? 'text-atlas-text-muted' : 'text-atlas-warning'}`}
        title={
          queues
            ? `Dispatched with ${site.style}; this reaches a queue.`
            : `Dispatched with ${site.style}; this runs the job in the same process.`
        }
      >
        {site.style}
        {site.delayed ? ' · delayed' : ''}
      </span>
    </div>
  );
}
