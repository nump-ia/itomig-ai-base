<?php
/**
 * @license     http://opensource.org/licenses/AGPL-3.0
 * @author      David Gümbel <david.guembel@itomig.de>
 */

namespace Itomig\iTop\AiBase\Test;

use Combodo\iTop\Test\UnitTest\ItopTestCase;
use Itomig\iTop\Extension\AIBase\Engine\SpeechToText\OpenAISpeechToTextEngine;
use Itomig\iTop\Extension\AIBase\Exception\AIConfigurationException;
use LLPhant\Audio\OpenAIAudio;

class OpenAISpeechToTextEngineTest extends ItopTestCase
{
	protected function setUp(): void
	{
		parent::setUp();
		$this->RequireOnceItopFile('/env-production/itomig-ai-base/vendor/autoload.php');
	}

	public function testGetEngineNameReturnsOpenAI(): void
	{
		static::assertSame('OpenAI', OpenAISpeechToTextEngine::GetEngineName());
	}

	public function testGetEngineAppliesDefaults(): void
	{
		$oEngine = OpenAISpeechToTextEngine::GetEngine([
			'api_key' => 'test-key',
		]);

		static::assertInstanceOf(OpenAISpeechToTextEngine::class, $oEngine);

		// No network call happens at construction time, only at transcribe()
		$oTranscriber = $oEngine->GetAudioTranscriber();

		static::assertInstanceOf(OpenAIAudio::class, $oTranscriber);
		static::assertSame(OpenAISpeechToTextEngine::DEFAULT_MODEL, $oTranscriber->model);
	}

	public function testGetEngineAppliesConfiguration(): void
	{
		$oEngine = OpenAISpeechToTextEngine::GetEngine([
			'api_key' => 'test-key',
			'url'     => 'https://stt.example.com/v1',
			'model'   => 'whisper-large-v3',
			'model_options' => ['language' => 'de'],
			'timeout' => 30,
		]);

		$oTranscriber = $oEngine->GetAudioTranscriber();

		static::assertSame('whisper-large-v3', $oTranscriber->model);
	}

	public function testGetEngineRejectsInvalidModelOptions(): void
	{
		$this->expectException(AIConfigurationException::class);
		OpenAISpeechToTextEngine::GetEngine([
			'api_key' => 'test-key',
			'model_options' => 'not-an-array',
		]);
	}
}
