import { useRef } from 'react';
// Same operation key for a retry of the same exact payload; new payload = deliberately new operation.
export function useOperationKey() {
  const last=useRef<{fingerprint:string;key:string}|null>(null);
  return (payload:unknown)=>{
    const fingerprint=JSON.stringify(payload);
    if(last.current?.fingerprint!==fingerprint) last.current={fingerprint,key:crypto.randomUUID()};
    return last.current.key;
  };
}
export function Confirm({children}:{children:string}) {return <p className="notice">{children}</p>;}
