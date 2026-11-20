import { t } from "../lib/i18n";
import { useEffect, useRef, useState } from 'react';
export default function SignaturePad({
  value,
  onChange
}) {
  const ref = useRef(null);
  const drawing = useRef(false);
  const [empty, setEmpty] = useState(!value);
  useEffect(() => {
    const c = ref.current;
    const ratio = window.devicePixelRatio || 1;
    c.width = c.offsetWidth * ratio;
    c.height = 180 * ratio;
    const ctx = c.getContext('2d');
    ctx.scale(ratio, ratio);
    ctx.lineWidth = 2.2;
    ctx.lineCap = 'round';
    ctx.strokeStyle = '#0E1B2C';
    if (value) {
      const img = new Image();
      img.onload = () => ctx.drawImage(img, 0, 0, c.offsetWidth, 180);
      img.src = value;
    }
  }, []);  

  const pos = e => {
    const r = ref.current.getBoundingClientRect();
    return [e.clientX - r.left, e.clientY - r.top];
  };
  const down = e => {
    drawing.current = true;
    const ctx = ref.current.getContext('2d');
    ctx.beginPath();
    ctx.moveTo(...pos(e));
    ref.current.setPointerCapture(e.pointerId);
  };
  const move = e => {
    if (!drawing.current) return;
    const ctx = ref.current.getContext('2d');
    ctx.lineTo(...pos(e));
    ctx.stroke();
  };
  const up = () => {
    if (!drawing.current) return;
    drawing.current = false;
    setEmpty(false);
    onChange(ref.current.toDataURL('image/png'));
  };
  const clear = () => {
    const c = ref.current;
    c.getContext('2d').clearRect(0, 0, c.width, c.height);
    setEmpty(true);
    onChange('');
  };
  return <div>
      <canvas ref={ref} onPointerDown={down} onPointerMove={move} onPointerUp={up} onPointerLeave={up} data-testid="enroll-signature-pad" className="w-full h-[180px] rounded-xl border-2 border-dashed border-ivory-3 bg-white touch-none cursor-crosshair" />
      <div className="flex justify-between mt-2 text-xs text-ink-3">
        <span data-testid="enroll-signature-status">{empty ? 'Sign with your mouse, finger, or stylus.' : 'Signature captured. Clear to sign again.'}</span>
        <button type="button" onClick={clear} className="underline hover:text-ink" data-testid="enroll-signature-clear">{t("Clear")}</button>
      </div>
    </div>;
}
