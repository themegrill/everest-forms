const PHP_ERROR = /PHP (Fatal error|Parse error|Recoverable fatal error|Warning|Notice|Deprecated):.*/;

/**
 * Log lines that should fail a run: any fatal error, and any smaller problem in one of our plugins.
 * Warnings from WordPress itself or other plugins are left out, because we cannot fix them.
 */
export function phpErrors(log: string): string[] {
  return log.split('\n').filter((line) => {
    const type = PHP_ERROR.exec(line)?.[1];
    return !!type && (/fatal|parse/i.test(type) || line.includes('/plugins/everest-forms'));
  });
}
