import { test as teardown } from '@playwright/test';
import { saveDebugLog } from '../utils/wp-env';

teardown('keep the PHP log with the test results', () => saveDebugLog());
