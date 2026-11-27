import { useState } from 'react';

export default function Greeting({ name = 'Admin' }) {
  const [count, setCount] = useState(0);
  return (
    <button
      type="button"
      onClick={() => setCount((c) => c + 1)}
      className="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white"
    >
      Hello {name}, clicked {count} times
    </button>
  );
}