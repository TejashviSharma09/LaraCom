import {defineConfig} from '@playwright/test';
const baseURL=process.env.LARACOM_E2E_BASE_URL||'http://127.0.0.1:8765';
const url=new URL(baseURL);
if(url.protocol!=='http:'||!['127.0.0.1','localhost'].includes(url.hostname))throw new Error('E2E requires an isolated localhost test server.');
export default defineConfig({testDir:'tests/browser',workers:1,fullyParallel:false,retries:0,timeout:45_000,
  use:{baseURL,headless:true,trace:'retain-on-failure',launchOptions:process.env.LARACOM_E2E_CHROME?{executablePath:process.env.LARACOM_E2E_CHROME,args:['--no-sandbox','--disable-dev-shm-usage']}:undefined}
});
