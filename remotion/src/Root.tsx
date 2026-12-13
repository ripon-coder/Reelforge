import React from 'react';
import { Composition, AbsoluteFill, Sequence } from 'remotion';

export interface SceneProp {
  id: string;
  chapter?: string | null;
  narration: string;
  audioPath?: string | null;
  imagePath?: string | null;
  durationSeconds: number;
}

export interface VideoProps {
  title: string;
  videoType: string;
  scenes: SceneProp[];
}

const ReelforgeComposition: React.FC<VideoProps> = ({ title, scenes }) => {
  const fps = 30;
  let frameOffset = 0;

  return (
    <AbsoluteFill style={{ backgroundColor: '#0f172a', color: '#f8fafc', fontFamily: 'sans-serif' }}>
      {scenes.map((scene) => {
        const durationInFrames = Math.max(30, Math.round((scene.durationSeconds || 3) * fps));
        const from = frameOffset;
        frameOffset += durationInFrames;

        return (
          <Sequence key={scene.id} from={from} durationInFrames={durationInFrames}>
            <AbsoluteFill style={{ justifyContent: 'center', alignItems: 'center', padding: 48 }}>
              <div style={{ fontSize: 36, fontWeight: 700, textAlign: 'center' }}>{scene.narration}</div>
            </AbsoluteFill>
          </Sequence>
        );
      })}
      {scenes.length === 0 && (
        <AbsoluteFill style={{ justifyContent: 'center', alignItems: 'center' }}>
          <div style={{ fontSize: 42, fontWeight: 700 }}>{title}</div>
        </AbsoluteFill>
      )}
    </AbsoluteFill>
  );
};

export const RemotionRoot: React.FC = () => {
  return (
    <>
      <Composition
        id="ShortVideo"
        component={ReelforgeComposition}
        durationInFrames={900}
        fps={30}
        width={1080}
        height={1920}
        defaultProps={{ title: 'Reelforge Short', videoType: 'short', scenes: [] }}
      />
      <Composition
        id="LongVideo"
        component={ReelforgeComposition}
        durationInFrames={9000}
        fps={30}
        width={1920}
        height={1080}
        defaultProps={{ title: 'Reelforge Long', videoType: 'long', scenes: [] }}
      />
    </>
  );
};
