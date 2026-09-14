import { enableAutoUnmount } from '@vue/test-utils';
import { afterEach } from 'vitest';

// Unmount every mounted component after each test so listeners, timers and
// body classes never leak from one test into the next.
enableAutoUnmount(afterEach);
